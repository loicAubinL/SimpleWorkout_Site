<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompteTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_personne_peut_modifier_son_compte(): void
    {

        // Préparer

        $user = User::factory()->create();

        // Agir

        $response = $this->actingAs($user)
            ->patch(route('account.update'), [
                'name' => 'Nouveau nom',
                'email' => 'nouveau@example.test',
            ]);

        // Vérifier

        $response->assertRedirect(route('account.show'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nouveau nom',
            'email' => 'nouveau@example.test',
        ]);
    }

    public function test_une_personne_peut_supprimer_son_compte_avec_le_bon_mot_de_passe(): void
    {

        // Préparer

        $user = User::factory()->create();

        // Agir

        $response = $this->actingAs($user)
            ->delete(route('account.destroy'), [
                'delete_password' => 'password',
            ]);

        // Vérifier

        $response->assertRedirect(route('accueil'));
        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
    }

    public function test_un_mauvais_mot_de_passe_empeche_la_suppression_du_compte(): void
    {

        // Préparer

        $user = User::factory()->create();

        // Agir

        $response = $this->actingAs($user)
            ->delete(route('account.destroy'), [
                'delete_password' => 'mauvais-mot-de-passe',
            ]);

        // Vérifier

        $response->assertSessionHasErrors('delete_password');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    public function test_un_visiteur_ne_peut_pas_modifier_un_compte(): void
    {

        // Préparer

        // Aucun compte connecté.

        // Agir

        $response = $this->patch(route('account.update'), [
            'name' => 'Nouveau nom',
            'email' => 'nouveau@example.test',
        ]);

        // Vérifier

        $response->assertRedirect(route('login'));
    }
}
