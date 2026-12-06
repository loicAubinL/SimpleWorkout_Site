<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListeWorkoutSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_liste_montre_mes_workouts(): void
    {

        // Préparer

        $user = User::factory()->create();
        WorkoutSplit::factory()->create([
            'user_id' => $user->id,
            'name' => 'Programme Alpha',
        ]);

        // Agir

        $response = $this->actingAs($user)
            ->get(route('workout-splits.index'));

        // Vérifier

        $response->assertOk();
        $response->assertSee('Programme Alpha');
    }

    public function test_la_liste_ne_montre_pas_le_workout_d_un_autre_compte(): void
    {

        // Préparer

        $user = User::factory()->create();
        WorkoutSplit::factory()->create([
            'user_id' => $user->id,
            'name' => 'Programme Alpha',
        ]);
        WorkoutSplit::factory()->create([
            'name' => 'Programme Bravo',
        ]);

        // Agir

        $response = $this->actingAs($user)
            ->get(route('workout-splits.index'));

        // Vérifier

        $response->assertSee('Programme Alpha');
        $response->assertDontSee('Programme Bravo');
    }

    public function test_un_visiteur_ne_peut_pas_voir_la_liste(): void
    {

        // Préparer

        // Aucun compte connecté.

        // Agir

        $response = $this->get(route('workout-splits.index'));

        // Vérifier

        $response->assertRedirect(route('login'));
    }
}
