<?php

namespace App\Http\Controllers;

use App\Http\Requests\EnregistrerWorkoutSplitRequest;
use App\Models\WorkoutSplit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Support\ProgrammeJson;
use Throwable;

class WorkoutSplitController extends Controller
{
    public function index(Request $request): View
    {
        $splits = $request->user()
            ->workoutSplits()
            ->withCount(['workoutDays', 'exercises'])
            ->orderByDesc('is_active')
            ->latest()
            ->paginate(12);

        return view('workout-splits.index', compact('splits'));
    }

    public function create(): View
    {
        return view('workout-splits.create');
    }

    public function store(EnregistrerWorkoutSplitRequest $request): RedirectResponse
    {
        // Le fichier (UploadedFile) ne doit pas partir dans create() : on ne garde que son chemin.
        $donnees = $request->safe()->except('program');
        $user = $request->user();
        $chemin = $this->stockerProgramme($request->file('program'));

        try {
            $split = DB::transaction(function () use ($user, $donnees, $chemin) {
                if ($donnees['is_active']) {
                    $user->workoutSplits()->update(['is_active' => false]);
                }

                return $user->workoutSplits()->create([...$donnees, 'program_path' => $chemin]);
            });
        } catch (Throwable $exception) {
            // Compensation : l'écriture en base a échoué, on ne laisse pas un fichier orphelin.
            if ($chemin) {
                Storage::disk('public')->delete($chemin);
            }
            throw $exception;
        }

        return redirect()->route('workout-splits.show', $split)
            ->with('status', __('interface.created'));
    }

    public function show(Request $request, WorkoutSplit $workoutSplit): View
    {
        Gate::authorize('view', $workoutSplit);

        $workoutSplit->load(['user:id,name', 'workoutDays.exercises'])
            ->loadCount('savedBy');

        $user = $request->user();

        // Programme JSON joint : résumé s'il suit le format, sinon aperçu JSON formaté.
        $programme = null;
        $apercu = null;
        if ($workoutSplit->program_path && Storage::disk('public')->exists($workoutSplit->program_path)) {
            $brut = Storage::disk('public')->get($workoutSplit->program_path);
            $programme = ProgrammeJson::lire($brut);
            $apercu = $programme ? null : json_encode(json_decode($brut), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }

        return view('workout-splits.show', [
            'apercu' => $apercu,
            'programme' => $programme,
            'split' => $workoutSplit,
            'estSauvegarde' => $user ? $user->savedWorkouts()->whereKey($workoutSplit->id)->exists() : false,
            'jourCourant' => $workoutSplit->currentDay(),
        ]);
    }

    public function edit(WorkoutSplit $workoutSplit): View
    {
        Gate::authorize('update', $workoutSplit);

        return view('workout-splits.edit', ['split' => $workoutSplit]);
    }

    public function update(EnregistrerWorkoutSplitRequest $request, WorkoutSplit $workoutSplit): RedirectResponse
    {
        Gate::authorize('update', $workoutSplit);
        $donnees = $request->safe()->except('program');
        $nouveauChemin = $this->stockerProgramme($request->file('program'));
        $ancienChemin = $workoutSplit->program_path;

        try {
            DB::transaction(function () use ($workoutSplit, $donnees, $nouveauChemin) {
                if ($donnees['is_active']) {
                    $this->desactiverLesAutres($workoutSplit);
                }

                // Sans nouveau fichier, on garde le chemin actuel.
                $workoutSplit->update([
                    ...$donnees,
                    ...($nouveauChemin ? ['program_path' => $nouveauChemin] : []),
                ]);
            });
        } catch (Throwable $exception) {
            // Compensation : on retire le nouveau fichier si la base n'a pas été mise à jour.
            if ($nouveauChemin) {
                Storage::disk('public')->delete($nouveauChemin);
            }
            throw $exception;
        }

        // Mise à jour réussie : l'ancien fichier remplacé n'est plus référencé.
        if ($nouveauChemin && $ancienChemin) {
            Storage::disk('public')->delete($ancienChemin);
        }

        return redirect()->route('workout-splits.show', $workoutSplit)
            ->with('status', __('interface.updated'));
    }

    public function destroy(Request $request, WorkoutSplit $workoutSplit): RedirectResponse
    {
        Gate::authorize('delete', $workoutSplit);
        $proprietaire = $workoutSplit->user_id;
        $ancienFichier = $workoutSplit->program_path;

        $workoutSplit->delete();

        // Fichier JSON hérité du chapitre 8, s'il existe encore.
        if ($ancienFichier) {
            Storage::disk('public')->delete($ancienFichier);
        }

        // Un responsable qui supprime le workout d'un autre compte revient à la fiche de ce compte.
        if ($proprietaire !== $request->user()->id && $request->user()->isManager()) {
            return redirect()->route('admin.users.show', $proprietaire)
                ->with('status', __('interface.deleted'));
        }

        return redirect()->route('workout-splits.index')
            ->with('status', __('interface.deleted'));
    }

    /**
     * Retire le fichier programme du workout (fichier sur le disque + program_path à null).
     */
    public function destroyProgram(WorkoutSplit $workoutSplit): RedirectResponse
    {
        Gate::authorize('update', $workoutSplit);
        $chemin = $workoutSplit->program_path;

        if ($chemin) {
            $workoutSplit->update(['program_path' => null]);
            Storage::disk('public')->delete($chemin);
        }

        return redirect()->route('workout-splits.edit', $workoutSplit)
            ->with('status', __('interface.file_removed'));
    }

    /**
     * Importe le programme JSON joint : crée les jours et exercices à la suite de ceux existants.
     * Tout ou rien (une seule transaction) ; format non reconnu ou fichier absent : message d'erreur.
     */
    public function importProgram(WorkoutSplit $workoutSplit): RedirectResponse
    {
        Gate::authorize('update', $workoutSplit);
        $retour = redirect()->route('workout-splits.show', $workoutSplit);
        $disque = Storage::disk('public');

        if (! $workoutSplit->program_path || ! $disque->exists($workoutSplit->program_path)) {
            return $retour->withErrors(['import' => __('interface.import_no_file')]);
        }

        $programme = ProgrammeJson::lire($disque->get($workoutSplit->program_path));
        if (! $programme) {
            return $retour->withErrors(['import' => __('interface.import_invalid')]);
        }

        DB::transaction(function () use ($workoutSplit, $programme) {
            // Les positions continuent après les jours existants (comme WorkoutDayController::store).
            $position = ($workoutSplit->workoutDays()->max('position') ?? -1) + 1;

            foreach ($programme['jours'] as $jour) {
                $jourCree = $workoutSplit->workoutDays()->create([
                    'name' => $jour['nom'],
                    'is_rest_day' => $jour['repos'],
                    'user_id' => $workoutSplit->user_id,
                    'position' => $position++,
                ]);

                foreach ($jour['exercices'] as $i => $exercice) {
                    $jourCree->exercises()->create([
                        'name' => $exercice['nom'],
                        'target_sets' => $exercice['series'],
                        'target_reps' => $exercice['repetitions'],
                        'rir' => $exercice['rir'],
                        'position' => $i,
                    ]);
                }
            }
        });

        return $retour->with('status', __('interface.import_done', ['count' => count($programme['jours'])]));
    }

    /**
     * Enregistre le fichier JSON téléversé sur le disque public.
     *
     * @param  UploadedFile|null  $fichier  fichier validé, ou null si rien n'a été envoyé
     * @return string|null  chemin relatif stocké en base, ou null sans fichier
     */
    private function stockerProgramme(?UploadedFile $fichier): ?string
    {
        // Nom aléatoire : on n'utilise jamais le nom fourni par le client.
        return $fichier?->storeAs('programmes', Str::random(40) . '.json', 'public');
    }

    /**
     * Définir comme workout actif (un seul à la fois par utilisateur).
     */
    public function activate(WorkoutSplit $workoutSplit): RedirectResponse
    {
        Gate::authorize('update', $workoutSplit);

        DB::transaction(function () use ($workoutSplit) {
            $this->desactiverLesAutres($workoutSplit);
            $workoutSplit->update(['is_active' => true]);
        });

        return back()->with('status', __('interface.activated'));
    }

    private function desactiverLesAutres(WorkoutSplit $workoutSplit): void
    {
        WorkoutSplit::where('user_id', $workoutSplit->user_id)
            ->whereKeyNot($workoutSplit->id)
            ->update(['is_active' => false]);
    }
}
