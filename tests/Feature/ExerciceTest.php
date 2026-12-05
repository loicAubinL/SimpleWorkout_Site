<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutDay;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExerciceTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_proprietaire_peut_ajouter_un_exercice_a_son_jour(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create();
        $jour = WorkoutDay::factory()->create([
            'workout_split_id' => $workout->id,
            'user_id' => $workout->user_id,
        ]);

        // Agir

        $response = $this->actingAs($workout->user)
            ->post(route('days.exercises.store', $jour), [
                'name' => 'Squat',
                'target_sets' => 3,
                'target_reps' => '8',
            ]);

        // Vérifier

        $response->assertRedirect(route('workout-splits.show', $workout) . '#jour-' . $jour->id);
        $this->assertDatabaseHas('exercises', [
            'name' => 'Squat',
            'workout_day_id' => $jour->id,
        ]);
    }

    public function test_un_autre_compte_ne_peut_pas_ajouter_un_exercice(): void
    {

        // Préparer

        $workout = WorkoutSplit::factory()->create();
        $jour = WorkoutDay::factory()->create([
            'workout_split_id' => $workout->id,
            'user_id' => $workout->user_id,
        ]);
        $autreUser = User::factory()->create();

        // Agir

        $response = $this->actingAs($autreUser)
            ->post(route('days.exercises.store', $jour), [
                'name' => 'Squat',
                'target_sets' => 3,
                'target_reps' => '8',
            ]);

        // Vérifier

        $response->assertForbidden();
        $this->assertDatabaseCount('exercises', 0);
    }
}
