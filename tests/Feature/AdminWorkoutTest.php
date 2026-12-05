<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutDay;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWorkoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_compte_manager_peut_creer_un_compte(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);

        // Agir

        $response = $this->actingAs($manager)
            ->post(route('admin.users.store'), [
                'name' => 'Nouveau membre',
                'email' => 'nouveau.membre@example.test',
                'role' => User::ROLE_MEMBER,
                'password' => 'mot-de-passe-test',
                'password_confirmation' => 'mot-de-passe-test',
            ]);

        // Vérifier

        $response->assertRedirect();
        $this->assertDatabaseHas('users', [
            'email' => 'nouveau.membre@example.test',
            'role' => User::ROLE_MEMBER,
        ]);
    }

    public function test_un_compte_manager_voit_la_fiche_d_un_utilisateur_avec_ses_workouts(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $membre = User::factory()->create();
        WorkoutSplit::factory()->create([
            'user_id' => $membre->id,
            'name' => 'Programme Delta',
        ]);

        // Agir

        $response = $this->actingAs($manager)
            ->get(route('admin.users.show', $membre));

        // Vérifier

        $response->assertOk();
        $response->assertSee('Programme Delta');
    }

    public function test_un_compte_manager_peut_creer_un_workout_pour_un_utilisateur(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $membre = User::factory()->create();

        // Agir

        $response = $this->actingAs($manager)
            ->post(route('admin.users.splits.store', $membre), [
                'name' => 'Programme Gamma',
            ]);

        // Vérifier

        $response->assertRedirect();
        $this->assertDatabaseHas('workout_splits', [
            'name' => 'Programme Gamma',
            'user_id' => $membre->id,
        ]);
        $this->assertDatabaseMissing('workout_splits', [
            'user_id' => $manager->id,
        ]);
    }

    public function test_un_compte_manager_peut_modifier_le_workout_d_un_autre(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $workout = WorkoutSplit::factory()->create();

        // Agir

        $response = $this->actingAs($manager)
            ->put(route('workout-splits.update', $workout), [
                'name' => 'Nouveau nom',
            ]);

        // Vérifier

        $response->assertRedirect(route('workout-splits.show', $workout));
        $this->assertDatabaseHas('workout_splits', [
            'id' => $workout->id,
            'name' => 'Nouveau nom',
        ]);
    }

    public function test_un_compte_manager_peut_supprimer_le_workout_d_un_autre(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $workout = WorkoutSplit::factory()->create();

        // Agir

        $response = $this->actingAs($manager)
            ->delete(route('workout-splits.destroy', $workout));

        // Vérifier

        $response->assertRedirect(route('admin.users.show', $workout->user_id));
        $this->assertDatabaseMissing('workout_splits', [
            'id' => $workout->id,
        ]);
    }

    public function test_un_compte_manager_peut_ajouter_un_exercice_dans_le_jour_d_un_autre(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $workout = WorkoutSplit::factory()->create();
        $jour = WorkoutDay::factory()->create([
            'workout_split_id' => $workout->id,
            'user_id' => $workout->user_id,
        ]);

        // Agir

        $response = $this->actingAs($manager)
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

    public function test_un_compte_membre_ne_peut_pas_creer_un_workout_pour_un_autre(): void
    {

        // Préparer

        $membre = User::factory()->create();
        $autreMembre = User::factory()->create();

        // Agir

        $response = $this->actingAs($membre)
            ->post(route('admin.users.splits.store', $autreMembre), [
                'name' => 'Programme Gamma',
            ]);

        // Vérifier

        $response->assertForbidden();
        $this->assertDatabaseCount('workout_splits', 0);
    }
}
