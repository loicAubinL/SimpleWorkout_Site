<?php

namespace Tests\Unit;

use App\Support\ProgrammeJson;
use PHPUnit\Framework\TestCase;

class LectureProgrammeJsonTest extends TestCase
{
    public function test_un_programme_valide_retourne_les_jours(): void
    {

        // Préparer

        $json = json_encode([
            'jours' => [
                [
                    'nom' => 'Upper',
                    'exercices' => [
                        ['nom' => 'Développé couché', 'series' => 4, 'repetitions' => '6-8'],
                    ],
                ],
                [
                    'nom' => 'Lower',
                    'exercices' => [
                        ['nom' => 'Squat', 'series' => 4, 'repetitions' => '6-8'],
                    ],
                ],
            ],
        ]);

        // Agir

        $programme = ProgrammeJson::lire($json);

        // Vérifier

        $this->assertCount(2, $programme['jours']);
        $this->assertSame('Upper', $programme['jours'][0]['nom']);
        $this->assertSame('Lower', $programme['jours'][1]['nom']);
    }

    public function test_un_json_sans_cle_jours_retourne_null(): void
    {

        // Préparer

        $json = json_encode([
            'nom' => 'Sans jours',
        ]);

        // Agir

        $programme = ProgrammeJson::lire($json);

        // Vérifier

        $this->assertNull($programme);
    }

    public function test_plus_de_14_jours_retourne_null(): void
    {

        // Préparer

        $jours = [];

        for ($i = 1; $i <= 15; $i++) {
            $jours[] = [
                'nom' => 'Jour ' . $i,
                'exercices' => [
                    ['nom' => 'Squat', 'series' => 4, 'repetitions' => '6-8'],
                ],
            ];
        }

        $json = json_encode([
            'jours' => $jours,
        ]);

        // Agir

        $programme = ProgrammeJson::lire($json);

        // Vérifier

        $this->assertNull($programme);
    }

    public function test_des_series_a_0_retournent_null(): void
    {

        // Préparer

        $json = json_encode([
            'jours' => [
                [
                    'nom' => 'Upper',
                    'exercices' => [
                        ['nom' => 'Squat', 'series' => 0, 'repetitions' => '6-8'],
                    ],
                ],
            ],
        ]);

        // Agir

        $programme = ProgrammeJson::lire($json);

        // Vérifier

        $this->assertNull($programme);
    }

    public function test_des_series_a_21_retournent_null(): void
    {

        // Préparer

        $json = json_encode([
            'jours' => [
                [
                    'nom' => 'Upper',
                    'exercices' => [
                        ['nom' => 'Squat', 'series' => 21, 'repetitions' => '6-8'],
                    ],
                ],
            ],
        ]);

        // Agir

        $programme = ProgrammeJson::lire($json);

        // Vérifier

        $this->assertNull($programme);
    }

    public function test_des_series_a_1_et_a_20_sont_acceptees(): void
    {

        // Préparer

        $json = json_encode([
            'jours' => [
                [
                    'nom' => 'Upper',
                    'exercices' => [
                        ['nom' => 'Squat', 'series' => 1, 'repetitions' => '6-8'],
                        ['nom' => 'Développé couché', 'series' => 20, 'repetitions' => '6-8'],
                    ],
                ],
            ],
        ]);

        // Agir

        $programme = ProgrammeJson::lire($json);

        // Vérifier

        $this->assertCount(2, $programme['jours'][0]['exercices']);
        $this->assertSame(1, $programme['jours'][0]['exercices'][0]['series']);
        $this->assertSame(20, $programme['jours'][0]['exercices'][1]['series']);
    }
}
