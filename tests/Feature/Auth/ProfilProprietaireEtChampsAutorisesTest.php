<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Écran « Profil » (profile/{user}/edit, profile/{user}/update).
 *
 * Deux trous cumulés :
 *  1. IDOR : rien ne vérifiait que {user} était l'utilisateur connecté ;
 *  2. mass assignment : le contrôleur enregistrait tout ce qui était posté
 *     ($request->except('password', 'agribusiness_id')), dans la limite du
 *     $fillable de User — username, phone, departement, buyer_id, is_active...
 *
 * Ces tests postent ce que ferait un utilisateur malveillant.
 */
class ProfilProprietaireEtChampsAutorisesTest extends TestCase
{
    use DatabaseTransactions;

    private const CHAMPS_SENSIBLES = [
        'username', 'phone', 'other_phone', 'type', 'departement', 'buyer_id',
        'is_active', 'agribusiness_id', 'reference', 'username_panelys',
        'lastname', 'firstname', 'password',
    ];

    private function makeUser(): User
    {
        return User::factory()->create([
            'password' => Hash::make('Ancien123'),
            'is_active' => 1,
            'first_activation' => 0,
        ]);
    }

    /** Les champs obligatoires de l'écran, tels que le formulaire les poste. */
    private function formulaire(User $user, array $extra = []): array
    {
        return array_merge([
            'fullname' => 'Jean Dupont',
            'email' => $user->email,
            'job' => 'Gestionnaire',
        ], $extra);
    }

    private function etat(User $user): array
    {
        return $user->fresh()->only(self::CHAMPS_SENSIBLES);
    }

    // --- IDOR -----------------------------------------------------------------

    public function test_modifier_le_profil_d_un_autre_utilisateur_est_interdit(): void
    {
        $victime = $this->makeUser();
        $attaquant = $this->makeUser();
        $avant = $victime->fresh()->only(array_merge(self::CHAMPS_SENSIBLES, ['email']));

        $this->actingAs($attaquant)
            ->post(route('backend.profile.update', $victime), $this->formulaire($victime, [
                'email' => 'pirate@example.test',
                'phone' => '0102030405',
                'is_active' => 0,
            ]))
            ->assertForbidden();

        $this->assertSame($avant, $victime->fresh()->only(array_merge(self::CHAMPS_SENSIBLES, ['email'])));
    }

    public function test_changer_le_mot_de_passe_d_un_autre_utilisateur_est_interdit(): void
    {
        $victime = $this->makeUser();
        $attaquant = $this->makeUser();
        $hashAvant = $victime->fresh()->password;

        $this->actingAs($attaquant)
            ->post(route('backend.profile.update', $victime), $this->formulaire($victime, [
                'current_password' => 'Ancien123',
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertForbidden();

        $this->assertSame($hashAvant, $victime->fresh()->password);
    }

    public function test_afficher_le_profil_d_un_autre_utilisateur_est_interdit(): void
    {
        $victime = $this->makeUser();
        $attaquant = $this->makeUser();

        $this->actingAs($attaquant)
            ->get(route('backend.profile.edit', $victime))
            ->assertForbidden();
    }

    public function test_afficher_son_propre_profil_reste_possible(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->get(route('backend.profile.edit', $user))
            ->assertOk()
            ->assertSee($user->phone)
            ->assertDontSee('name="phone"', false);
    }

    // --- Mass assignment ------------------------------------------------------

    public function test_les_champs_sensibles_postes_sur_son_propre_profil_sont_ignores(): void
    {
        $user = $this->makeUser();
        $avant = $this->etat($user);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'username' => 'pirate_' . $user->id,
                'phone' => '0102030405',
                'other_phone' => '0102030406',
                'type' => 'ADMIN',
                'departement' => 'AUTRE-DEPARTEMENT',
                'buyer_id' => 999999,
                'is_active' => 0,
                'agribusiness_id' => 999999,
                'reference' => 'REF-PIRATE',
                'username_panelys' => 'pirate',
                'lastname' => 'Pirate',
                'firstname' => 'Pirate',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame($avant, $this->etat($user));
    }

    public function test_l_email_reste_modifiable_sur_son_propre_profil(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => 'nouvel.email.' . $user->id . '@example.test',
                // Exigé depuis : voir ProfilChangementEmailSecuriseTest.
                'current_password' => 'Ancien123',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame('nouvel.email.' . $user->id . '@example.test', $user->fresh()->email);
    }

    public function test_l_email_d_un_autre_compte_est_refuse_proprement(): void
    {
        $autre = $this->makeUser();
        $user = $this->makeUser();
        $emailAvant = $user->email;

        // Avant : violation de l'index unique, donc une page 500.
        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $autre->email,
            ]))
            ->assertSessionHasErrors('email');

        $this->assertSame($emailAvant, $user->fresh()->email);
    }

    public function test_le_mot_de_passe_reste_modifiable_sur_son_propre_profil(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => 'Ancien123',
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertTrue(Hash::check('Nouveau123', $user->fresh()->password));
    }

    public function test_le_formulaire_n_exige_plus_le_telephone(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');
    }

    // --- Recette QA : cas complémentaires ----------------------------------------

    public function test_un_visiteur_non_connecte_ne_peut_ni_afficher_ni_modifier_un_profil(): void
    {
        $victime = $this->makeUser();
        $avant = $victime->fresh()->only(array_merge(self::CHAMPS_SENSIBLES, ['email']));

        $get = $this->get(route('backend.profile.edit', $victime));
        $this->assertContains($get->getStatusCode(), [302, 401, 403]);
        $this->assertGuest();

        $post = $this->post(route('backend.profile.update', $victime), $this->formulaire($victime, [
            'email' => 'pirate@example.test',
            'phone' => '0102030405',
            'is_active' => 0,
        ]));
        $this->assertContains($post->getStatusCode(), [302, 401, 403]);
        $post->assertSessionMissing('status');

        $this->assertSame($avant, $victime->fresh()->only(array_merge(self::CHAMPS_SENSIBLES, ['email'])));
    }

    public function test_un_identifiant_inexistant_renvoie_404(): void
    {
        $user = $this->makeUser();
        $inexistant = (string) \Illuminate\Support\Str::uuid();

        $this->actingAs($user)
            ->get(route('backend.profile.edit', ['user' => $inexistant]))
            ->assertNotFound();

        $this->actingAs($user)
            ->post(route('backend.profile.update', ['user' => $inexistant]), $this->formulaire($user))
            ->assertNotFound();
    }

    public function test_un_mauvais_ancien_mot_de_passe_sur_son_profil_ne_change_rien(): void
    {
        $user = $this->makeUser();
        $hashAvant = $user->fresh()->password;
        $emailAvant = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => 'autre.' . $user->id . '@example.test',
                'current_password' => 'Mauvais123',
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHas('status', 'error');

        $this->assertSame($hashAvant, $user->fresh()->password);
        // Le refus du mot de passe bloque aussi l'enregistrement de l'email.
        $this->assertSame($emailAvant, $user->fresh()->email);
    }

    public function test_un_mot_de_passe_faible_sur_son_profil_est_refuse(): void
    {
        $user = $this->makeUser();
        $hashAvant = $user->fresh()->password;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => 'Ancien123',
                'password' => 'aaaa',
                'password_confirmation' => 'aaaa',
            ]))
            ->assertSessionHas('status', 'error');

        $this->assertSame($hashAvant, $user->fresh()->password);
    }

    public function test_une_confirmation_differente_est_refusee(): void
    {
        $user = $this->makeUser();
        $hashAvant = $user->fresh()->password;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => 'Ancien123',
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau456',
            ]))
            ->assertSessionHasErrors('password');

        $this->assertSame($hashAvant, $user->fresh()->password);
    }

    public function test_un_nouveau_mot_de_passe_sans_ancien_mot_de_passe_est_refuse(): void
    {
        $user = $this->makeUser();
        $hashAvant = $user->fresh()->password;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHasErrors('current_password');

        $this->assertSame($hashAvant, $user->fresh()->password);
    }

    /** @dataProvider emailsInvalides */
    public function test_un_email_invalide_est_refuse($email): void
    {
        $user = $this->makeUser();
        $emailAvant = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, ['email' => $email]))
            ->assertSessionHasErrors('email');

        $this->assertSame($emailAvant, $user->fresh()->email);
    }

    public function emailsInvalides(): array
    {
        return [
            'vide' => [''],
            'sans arobase' => ['pas-un-email'],
            'trop long' => [str_repeat('a', 250) . '@ex.test'],
        ];
    }

    public function test_l_email_d_un_autre_compte_en_casse_differente_ne_provoque_pas_d_erreur_500(): void
    {
        $autre = $this->makeUser();
        $user = $this->makeUser();

        $reponse = $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => strtoupper($autre->email),
            ]));

        $this->assertNotSame(500, $reponse->getStatusCode());
    }
}
