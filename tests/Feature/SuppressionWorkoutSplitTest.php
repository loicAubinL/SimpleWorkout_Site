<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuppressionWorkoutSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_proprietaire_peut_supprimer_son_workout(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create();

        // Agir

        $response = $this->actingAs($workout->user)
            ->delete(route('workout-splits.destroy', $workout));

        // Vérifier

        $response->assertRedirect(route('workout-splits.index'));
        $this->assertDatabaseMissing('workout_splits', [
            'id' => $workout->id,
        ]);
    }

    public function test_un_autre_compte_ne_peut_pas_supprimer_le_workout(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create();
        $autreUser = User::factory()->create();

        // Agir

        $response = $this->actingAs($autreUser)
            ->delete(route('workout-splits.destroy', $workout));

        // Vérifier

        $response->assertForbidden();
        $this->assertDatabaseHas('workout_splits', [
            'id' => $workout->id,
        ]);
    }

    public function test_un_visiteur_ne_peut_pas_supprimer_le_workout(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create();

        // Agir

        $response = $this->delete(route('workout-splits.destroy', $workout));

        // Vérifier

        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('workout_splits', [
            'id' => $workout->id,
        ]);
    }
}
