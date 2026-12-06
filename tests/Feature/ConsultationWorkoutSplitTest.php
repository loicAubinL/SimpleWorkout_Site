<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultationWorkoutSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_visiteur_peut_voir_un_workout_public(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create([
            'is_public' => true,
            'name' => 'Push Pull Legs',
        ]);

        // Agir

        $response = $this->get(route('workout-splits.show', $workout));

        // Vérifier

        $response->assertOk();
        $response->assertSee('Push Pull Legs');
    }

    public function test_un_autre_compte_ne_peut_pas_voir_un_workout_prive(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create();
        $autreUser = User::factory()->create();

        // Agir

        $response = $this->actingAs($autreUser)
            ->get(route('workout-splits.show', $workout));

        // Vérifier

        $response->assertForbidden();
    }

    public function test_un_workout_inexistant_retourne_404(): void
    {

        // Préparer

        // Aucun workout en base.

        // Agir

        $response = $this->get(route('workout-splits.show', 999));

        // Vérifier

        $response->assertNotFound();
    }
}
