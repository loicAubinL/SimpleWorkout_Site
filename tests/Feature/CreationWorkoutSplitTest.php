<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreationWorkoutSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_personne_connectee_peut_creer_un_workout(): void
    {


        // Préparer

        $user = User::factory()->create();

        // Agir

        $response = $this->actingAs($user)->post(route('workout-splits.store'), [
            'name' => 'Push Pull Leg',
        ]);

        // Vérifier

        $response->assertRedirect();
        $this->assertDatabaseHas('workout_splits', [
            'name' => 'Push Pull Leg',
            'user_id' => $user->id,
        ]);
    }

    public function test_un_nom_vide_est_refuse(): void
    {

        // Préparer

        $user = User::factory()->create();

        // Agir

        $this->actingAs($user)
            ->post(route('workout-splits.store'), [
                'name' => '',
            ])
            ->assertSessionHasErrors('name');

        // Vérifier 

        $this->assertDatabaseCount('workout_splits', 0);
    }
}
