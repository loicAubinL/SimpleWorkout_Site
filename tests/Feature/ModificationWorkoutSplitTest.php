<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModificationWorkoutSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_proprietaire_peut_modifier_son_workout(): void
    {
        $split = WorkoutSplit::factory()->create();

        $this->actingAs($split->user)
            ->put(route('workout-splits.update', $split), [
                'name' => 'Nouveau nom',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('workout_splits', [
            'id' => $split->id,
            'name' => 'Nouveau nom',
        ]);
    }

    public function test_un_autre_compte_ne_peut_pas_modifier_le_workout(): void
    {
        $split = WorkoutSplit::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->put(route('workout-splits.update', $split), [
                'name' => 'Tentative',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('workout_splits', [
            'id' => $split->id,
            'name' => $split->name,
            'user_id' => $split->user_id,
        ]);
    }

    public function test_un_visiteur_ne_peut_pas_modifier_le_workout(): void
    {
        $split = WorkoutSplit::factory()->create();

        $this->put(route('workout-splits.update', $split), [
            'name' => 'Tentative',
        ])
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('workout_splits', [
            'id' => $split->id,
            'name' => $split->name,
        ]);
    }
}
