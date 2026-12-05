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
}
