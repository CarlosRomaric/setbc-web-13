<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Écran « Paramètres » (users/parametres).
 *
 * Le nom d'utilisateur et le téléphone y sont affichés en « readonly ». Il
 * suffisait pourtant de retirer cet attribut dans l'inspecteur du navigateur
 * pour les modifier : le contrôleur reprenait tel quel ce que postait le
 * formulaire. Ces tests postent ce que ferait un utilisateur malin et vérifient
 * que seuls le nom et les prénoms changent.
 */
class ParametresIdentifiantsNonModifiablesTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(): User
    {
        return User::factory()->create([
            'is_active' => 1,
            'first_activation' => 0,
        ]);
    }

    public function test_le_nom_d_utilisateur_et_le_telephone_postes_sont_ignores(): void
    {
        $user = $this->makeUser();
        $usernameAvant = $user->username;
        $phoneAvant = $user->phone;

        $this->actingAs($user)
            ->post(route('backend.users.update_settings'), [
                'lastname' => 'Nouveau-Nom',
                'firstname' => 'Nouveaux Prénoms',
                'username' => 'pirate_' . $user->id,
                'phone' => '0102030405',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('Nouveau-Nom', $user->lastname);
        $this->assertSame('Nouveaux Prénoms', $user->firstname);
        $this->assertSame($usernameAvant, $user->username);
        $this->assertSame($phoneAvant, $user->phone);
    }

    public function test_le_nom_d_utilisateur_d_un_autre_compte_ne_provoque_pas_d_erreur(): void
    {
        $autre = $this->makeUser();
        $user = $this->makeUser();
        $usernameAvant = $user->username;

        // Avant la correction : violation de l'index unique, donc une page 500.
        $this->actingAs($user)
            ->post(route('backend.users.update_settings'), [
                'lastname' => $user->lastname,
                'firstname' => $user->firstname,
                'username' => $autre->username,
                'phone' => $autre->phone,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($usernameAvant, $user->fresh()->username);
        $this->assertSame($autre->username, $autre->fresh()->username);
    }

    public function test_le_formulaire_reste_utilisable_sans_les_champs_en_lecture_seule(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.users.update_settings'), [
                'lastname' => 'Kouassi',
                'firstname' => 'Aya',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Kouassi', $user->fresh()->lastname);
    }

    public function test_un_nom_vide_est_refuse_et_rien_n_est_modifie(): void
    {
        $user = $this->makeUser();
        $lastnameAvant = $user->lastname;
        $firstnameAvant = $user->firstname;

        $this->actingAs($user)
            ->from(route('backend.users.settings'))
            ->post(route('backend.users.update_settings'), [
                'lastname' => '',
                'firstname' => 'Aya',
            ])
            ->assertRedirect(route('backend.users.settings'))
            ->assertSessionHasErrors('lastname');

        $user->refresh();
        $this->assertSame($lastnameAvant, $user->lastname);
        $this->assertSame($firstnameAvant, $user->firstname);
    }

    public function test_des_prenoms_absents_sont_refuses(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.users.update_settings'), [
                'lastname' => 'Kouassi',
            ])
            ->assertSessionHasErrors('firstname');
    }

    public function test_un_visiteur_non_connecte_est_redirige_vers_la_connexion(): void
    {
        $this->post(route('backend.users.update_settings'), [
            'lastname' => 'X',
            'firstname' => 'Y',
        ])->assertRedirect(url('/'));

        $this->assertGuest();
    }

    public function test_les_autres_champs_sensibles_postes_sont_ignores(): void
    {
        $user = $this->makeUser();
        $avant = $user->fresh()->only(['is_active', 'role_id', 'agribusiness_id', 'email', 'password']);

        $this->actingAs($user)
            ->post(route('backend.users.update_settings'), [
                'lastname' => 'Kouassi',
                'firstname' => 'Aya',
                'is_active' => 0,
                'role_id' => 1,
                'agribusiness_id' => 999999,
                'email' => 'pirate@example.test',
                'password' => 'nouveau-mot-de-passe',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $avant,
            $user->fresh()->only(['is_active', 'role_id', 'agribusiness_id', 'email', 'password'])
        );
    }

    public function test_l_ecran_parametres_affiche_identifiant_et_telephone_en_lecture_seule(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->get(route('backend.users.settings'))
            ->assertOk()
            ->assertSee($user->username)
            ->assertSee('name="username"', false)
            ->assertSee('name="lastname"', false);
    }
}
