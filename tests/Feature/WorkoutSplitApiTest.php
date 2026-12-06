<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkoutSplitApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_liste_exclut_les_workouts_prives(): void
    {
        WorkoutSplit::factory()->create(['name' => 'Workout public', 'is_public' => true]);
        WorkoutSplit::factory()->create(['name' => 'Workout prive', 'is_public' => false]);

        $this->getJson('/api/workout-splits')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Workout public')
            ->assertJsonStructure(['links', 'meta']);
    }

    public function test_un_workout_absent_retourne_404(): void
    {
        $this->getJson('/api/workout-splits/99999')
            ->assertNotFound();
    }

    public function test_un_visiteur_ne_peut_pas_modifier_un_workout(): void
    {
        $user = User::factory()->create();
        $workoutSplit = WorkoutSplit::factory()->for($user)->create(['name' => 'Nom original']);

        $this->patchJson("/api/workout-splits/{$workoutSplit->id}", [
            'name' => 'Nom pas modifier',
        ])->assertStatus(401);

        $this->assertDatabaseHas('workout_splits', [
            'id' => $workoutSplit->id,
            'name' => 'Nom original',
        ]);
    }

    public function test_le_proprietaire_peut_modifier_son_workout(): void
    {
        $user = User::factory()->create();
        $workoutSplit = WorkoutSplit::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->patchJson("/api/workout-splits/{$workoutSplit->id}", [
            'name' => 'Nom modifie',
        ])->assertOk()->assertJsonPath('data.name', 'Nom modifie');

        $this->assertDatabaseHas('workout_splits', [
            'id' => $workoutSplit->id,
            'name' => 'Nom modifie',
        ]);
    }

    public function test_un_autre_compte_ne_peut_pas_modifier_le_workout(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $workoutSplit = WorkoutSplit::factory()->for($user1)->create(['name' => 'Nom original']);
        Sanctum::actingAs($user2);

        $this->patchJson("/api/workout-splits/{$workoutSplit->id}", [
            'name' => 'Nom modifie',
        ])->assertForbidden();

        $this->assertDatabaseHas('workout_splits', [
            'id' => $workoutSplit->id,
            'name' => 'Nom original',
        ]);
    }

    public function test_la_creation_utilise_le_compte_connecte(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/workout-splits', [
            'name' => 'Cree par API',
            'user_id' => $other->id,
        ])->assertStatus(201)
            ->assertJsonPath('data.name', 'Cree par API');

        $this->assertDatabaseHas('workout_splits', [
            'name' => 'Cree par API',
            'user_id' => $user->id,
        ]);
    }

    public function test_le_proprietaire_peut_supprimer_son_workout(): void
    {
        $user = User::factory()->create();
        $workoutSplit = WorkoutSplit::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->deleteJson("/api/workout-splits/{$workoutSplit->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('workout_splits', [
            'id' => $workoutSplit->id,
        ]);
    }

    public function test_une_creation_invalide_retourne_422(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_MEMBER]);
        Sanctum::actingAs($user);

        $this->postJson('/api/workout-splits', [
            'name' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseCount('workout_splits', 0);
    }
}
