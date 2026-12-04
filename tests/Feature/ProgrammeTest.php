<?php

// Tests du fichier programme JSON d'un workout : téléversement, remplacement, validation,
// retrait (route destroyProgram), autorisation et copie.

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProgrammeTest extends TestCase
{
    use RefreshDatabase;

    /** Fausse un disque public vide pour chaque test. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    /** Fabrique un faux fichier JSON (ou autre contenu/nom) à téléverser. */
    private function fichier(string $nom = 'p.json', string $contenu = '{"a":1}'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $contenu);
    }

    public function test_televerser_un_programme_a_la_creation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/workout-splits', ['name' => 'PPL', 'program' => $this->fichier()])
            ->assertRedirect();

        $split = WorkoutSplit::firstOrFail();
        $this->assertNotNull($split->program_path);
        Storage::disk('public')->assertExists($split->program_path);
        // Format non reconnu : l'aperçu JSON formaté (repliable) est affiché sur la fiche.
        $this->actingAs($user)->get("/workout-splits/{$split->id}")->assertOk()->assertSee('&quot;a&quot;: 1', false);
    }

    public function test_remplacer_le_programme_supprime_l_ancien_fichier(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/workout-splits', ['name' => 'PPL', 'program' => $this->fichier()]);
        $split = WorkoutSplit::firstOrFail();
        $ancien = $split->program_path;

        $this->actingAs($user)
            ->patch("/workout-splits/{$split->id}", ['name' => 'PPL', 'program' => $this->fichier('n.json', '{"b":2}')])
            ->assertRedirect();

        $nouveau = $split->fresh()->program_path;
        $this->assertNotSame($ancien, $nouveau);
        Storage::disk('public')->assertMissing($ancien);
        Storage::disk('public')->assertExists($nouveau);
    }

    public function test_refuse_un_json_invalide_et_un_fichier_txt(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/workout-splits', ['name' => 'A', 'program' => $this->fichier('p.json', '{pas du json')])
            ->assertSessionHasErrors('program');
        $this->actingAs($user)
            ->post('/workout-splits', ['name' => 'B', 'program' => $this->fichier('p.txt', '{"a":1}')])
            ->assertSessionHasErrors('program');

        $this->assertSame(0, WorkoutSplit::count());
    }

    public function test_retirer_le_programme(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/workout-splits', ['name' => 'PPL', 'program' => $this->fichier()]);
        $split = WorkoutSplit::firstOrFail();
        $chemin = $split->program_path;

        $this->actingAs($user)->delete("/workout-splits/{$split->id}/programme")
            ->assertRedirect("/workout-splits/{$split->id}/edit");

        $this->assertNull($split->fresh()->program_path);
        Storage::disk('public')->assertMissing($chemin);
    }

    public function test_un_autre_membre_ne_peut_pas_retirer_le_programme(): void
    {
        $proprietaire = User::factory()->create();
        $this->actingAs($proprietaire)->post('/workout-splits', ['name' => 'PPL', 'is_public' => '1', 'program' => $this->fichier()]);
        $split = WorkoutSplit::firstOrFail();

        $this->actingAs(User::factory()->create())
            ->delete("/workout-splits/{$split->id}/programme")
            ->assertForbidden();

        $this->assertNotNull($split->fresh()->program_path);
    }

    public function test_la_copie_ne_reprend_pas_le_fichier_programme(): void
    {
        $proprietaire = User::factory()->create();
        $this->actingAs($proprietaire)->post('/workout-splits', ['name' => 'PPL', 'is_public' => '1', 'program' => $this->fichier()]);
        $split = WorkoutSplit::firstOrFail();

        $this->actingAs(User::factory()->create())->post("/workout-splits/{$split->id}/copier")->assertRedirect();

        $copie = WorkoutSplit::whereKeyNot($split->id)->firstOrFail();
        $this->assertNull($copie->program_path);
    }

    /** Contenu du programme de démo Push Pull Legs. */
    private function programmeDemo(): string
    {
        return file_get_contents(base_path('docs/demo/programme-push-pull-legs.json'));
    }

    /** Crée un workout du membre avec un jour existant, et y joint le contenu donné comme programme. */
    private function splitAvecProgramme(User $user, string $contenu): WorkoutSplit
    {
        $this->actingAs($user)->post('/workout-splits', ['name' => 'PPL', 'is_public' => '1', 'program' => $this->fichier('p.json', $contenu)]);
        $split = WorkoutSplit::firstOrFail();
        $split->workoutDays()->create(['name' => 'Existant', 'user_id' => $user->id, 'position' => 0]);

        return $split;
    }

    public function test_importer_le_programme_cree_jours_et_exercices_apres_l_existant(): void
    {
        $user = User::factory()->create();
        $split = $this->splitAvecProgramme($user, $this->programmeDemo());

        $this->actingAs($user)->post("/workout-splits/{$split->id}/programme/importer")
            ->assertRedirect("/workout-splits/{$split->id}")->assertSessionHas('status');

        $jours = $split->workoutDays()->orderBy('position')->get();
        $this->assertSame(['Existant', 'Push'], $jours->take(2)->pluck('name')->all());
        $this->assertSame([0, 1, 2, 3], $jours->take(4)->pluck('position')->all());
        $push = $jours[1];
        $this->assertSame($user->id, $push->user_id);
        $this->assertSame('Développé couché', $push->exercises->first()->name);
        $this->assertSame(4, $push->exercises->first()->target_sets);
        $this->assertSame('6-8', $push->exercises->first()->target_reps);
        $this->assertSame(2, $push->exercises->first()->rir);
        $this->assertSame(0, $push->exercises->first()->position);
    }

    public function test_la_fiche_affiche_le_resume_et_le_bouton_d_import(): void
    {
        $user = User::factory()->create();
        $split = $this->splitAvecProgramme($user, $this->programmeDemo());

        $this->actingAs($user)->get("/workout-splits/{$split->id}")->assertOk()
            ->assertSee('Développé couché — 4 × 6-8, RIR 2')
            ->assertSee(route('workout-splits.program.import', $split), false);
        // Un autre membre voit le résumé mais pas le bouton d'import.
        $this->actingAs(User::factory()->create())->get("/workout-splits/{$split->id}")->assertOk()
            ->assertSee('Développé couché')
            ->assertDontSee(route('workout-splits.program.import', $split), false);
    }

    public function test_un_autre_membre_ne_peut_pas_importer(): void
    {
        $split = $this->splitAvecProgramme(User::factory()->create(), $this->programmeDemo());

        $this->actingAs(User::factory()->create())->post("/workout-splits/{$split->id}/programme/importer")
            ->assertForbidden();

        $this->assertSame(1, $split->workoutDays()->count());
    }

    public function test_un_format_non_reconnu_n_importe_rien(): void
    {
        $user = User::factory()->create();
        $split = $this->splitAvecProgramme($user, '{"jours":[{"nom":"X","exercices":["Dips"]}]}');

        $this->actingAs($user)->post("/workout-splits/{$split->id}/programme/importer")
            ->assertRedirect("/workout-splits/{$split->id}")->assertSessionHasErrors('import');

        $this->assertSame(1, $split->workoutDays()->count());
    }

    public function test_importer_sans_fichier_renvoie_une_erreur(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/workout-splits', ['name' => 'PPL']);
        $split = WorkoutSplit::firstOrFail();

        $this->actingAs($user)->post("/workout-splits/{$split->id}/programme/importer")
            ->assertSessionHasErrors('import');

        $this->assertSame(0, $split->workoutDays()->count());
    }
}
