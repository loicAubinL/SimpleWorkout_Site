<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConnexionTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_personne_peut_se_connecter_avec_les_bons_identifiants(): void
    {

        // Préparer

        $user = User::factory()->create();

        // Agir

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        // Vérifier

        $response->assertRedirect(route('accueil'));
        $this->assertAuthenticated();
    }

    public function test_un_mauvais_mot_de_passe_est_refuse(): void
    {

        // Préparer

        $user = User::factory()->create();

        // Agir

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'mauvais-mot-de-passe',
        ]);

        // Vérifier

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
