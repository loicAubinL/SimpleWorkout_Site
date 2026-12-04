<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProgrammeJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_workout_peut_recevoir_un_programme_json(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('workout-splits.store'), [
            'name' => 'Avec programme',
            'program' => UploadedFile::fake()->createWithContent('programme.json', '{"jours": []}'),
        ])->assertRedirect();

        $split = WorkoutSplit::firstOrFail();
        Storage::disk('public')->assertExists($split->program_path);
    }
    public function test_un_fichier_json_invalide_est_refuse(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('workout-splits.store'), [
            'name' => 'Avec programme',
            'program' => UploadedFile::fake()->createWithContent('programme.json', '{pas du json'),
        ])->assertSessionHasErrors('program');

        $this->assertDatabaseCount('workout_splits', 0);
    }
}
