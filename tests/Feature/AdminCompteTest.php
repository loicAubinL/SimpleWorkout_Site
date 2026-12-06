<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCompteTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_compte_manager_peut_voir_la_liste_des_comptes(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);

        // Agir

        $response = $this->actingAs($manager)
            ->get(route('admin.users.index'));

        // Vérifier

        $response->assertOk();
    }

    public function test_un_compte_membre_ne_peut_pas_voir_la_liste_des_comptes(): void
    {

        // Préparer

        $membre = User::factory()->create();

        // Agir

        $response = $this->actingAs($membre)
            ->get(route('admin.users.index'));

        // Vérifier

        $response->assertForbidden();
    }

    public function test_un_visiteur_ne_peut_pas_voir_la_liste_des_comptes(): void
    {

        // Préparer

        // Aucun compte connecté.

        // Agir

        $response = $this->get(route('admin.users.index'));

        // Vérifier

        $response->assertRedirect(route('login'));
    }

    public function test_un_compte_manager_peut_modifier_un_compte_membre(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $membre = User::factory()->create();

        // Agir

        $response = $this->actingAs($manager)
            ->put(route('admin.users.update', $membre), [
                'name' => 'Nouveau nom',
                'email' => 'nouveau@example.test',
                'role' => User::ROLE_MEMBER,
            ]);

        // Vérifier

        $response->assertRedirect(route('admin.users.show', $membre));
        $this->assertDatabaseHas('users', [
            'id' => $membre->id,
            'name' => 'Nouveau nom',
            'email' => 'nouveau@example.test',
        ]);
    }

    public function test_un_compte_manager_peut_supprimer_un_compte_membre(): void
    {

        // Préparer

        $manager = User::factory()->create([
            'role' => User::ROLE_MANAGER,
        ]);
        $membre = User::factory()->create();

        // Agir

        $response = $this->actingAs($manager)
            ->delete(route('admin.users.destroy', $membre));

        // Vérifier

        $response->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseMissing('users', [
            'id' => $membre->id,
        ]);
    }

    public function test_un_compte_membre_ne_peut_pas_supprimer_un_autre_compte(): void
    {

        // Préparer

        $membre = User::factory()->create();
        $autreMembre = User::factory()->create();

        // Agir

        $response = $this->actingAs($membre)
            ->delete(route('admin.users.destroy', $autreMembre));

        // Vérifier

        $response->assertForbidden();
        $this->assertDatabaseHas('users', [
            'id' => $autreMembre->id,
        ]);
    }
}
