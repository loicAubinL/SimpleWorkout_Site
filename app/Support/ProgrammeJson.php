<?php

// Lecture et validation d'un fichier programme JSON (format docs/demo/*.json).
// Utilisé par WorkoutSplitController (résumé sur la fiche + import dans le workout).

namespace App\Support;

class ProgrammeJson
{
    /** Limites anti-fichier abusif et alignées sur EnregistrerJourRequest / EnregistrerExerciceRequest. */
    public const MAX_JOURS = 14;
    public const MAX_EXERCICES = 30;

    /**
     * Lit un contenu JSON et le normalise si c'est un programme valide.
     *
     * @param  string  $json  contenu brut du fichier
     * @return array|null  ['nom' => ?string, 'jours' => [['nom', 'repos', 'exercices' => [['nom', 'series', 'repetitions', 'rir']]]]],
     *                     ou null si le format n'est pas reconnu
     */
    public static function lire(string $json): ?array
    {
        $data = json_decode($json, true);
        $jours = is_array($data) ? ($data['jours'] ?? null) : null;

        if (! is_array($jours) || ! array_is_list($jours) || $jours === [] || count($jours) > self::MAX_JOURS) {
            return null;
        }

        $resultat = [
            'nom' => isset($data['nom']) && is_string($data['nom']) ? mb_substr($data['nom'], 0, 100) : null,
            'jours' => [],
        ];

        foreach ($jours as $jour) {
            $exercices = is_array($jour) ? ($jour['exercices'] ?? []) : null;
            $nom = self::texte($jour['nom'] ?? null, 100);

            if ($nom === null || ! is_array($exercices) || ! array_is_list($exercices) || count($exercices) > self::MAX_EXERCICES) {
                return null;
            }

            $jourNormalise = ['nom' => $nom, 'repos' => ($jour['repos'] ?? false) === true, 'exercices' => []];

            foreach ($exercices as $exercice) {
                $nomExo = is_array($exercice) ? self::texte($exercice['nom'] ?? null, 100) : null;
                $series = $exercice['series'] ?? null;
                $reps = $exercice['repetitions'] ?? null;
                $rir = $exercice['rir'] ?? null;

                // Séries entier 1..20, répétitions texte/nombre (« 6-8 », 10), RIR optionnel entier 0..10.
                if ($nomExo === null || ! is_int($series) || $series < 1 || $series > 20
                    || ! (is_string($reps) || is_int($reps)) || self::texte((string) $reps, 20) === null
                    || ($rir !== null && (! is_int($rir) || $rir < 0 || $rir > 10))) {
                    return null;
                }

                $jourNormalise['exercices'][] = [
                    'nom' => $nomExo,
                    'series' => $series,
                    'repetitions' => self::texte((string) $reps, 20),
                    'rir' => $rir,
                ];
            }

            $resultat['jours'][] = $jourNormalise;
        }

        return $resultat;
    }

    /**
     * Texte non vide, nettoyé et tronqué à la longueur max ; null si absent ou pas une chaîne.
     */
    private static function texte(mixed $valeur, int $max): ?string
    {
        $texte = is_string($valeur) ? trim($valeur) : '';

        return $texte === '' ? null : mb_substr($texte, 0, $max);
    }
}
