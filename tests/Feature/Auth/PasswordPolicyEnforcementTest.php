<?php

namespace Tests\Feature\Auth;

use App\Models\PasswordReset;
use App\Models\User;
use App\Services\Auth\PasswordPolicy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA POLITIQUE DE MOT DE PASSE EST-ELLE APPLIQUÉE PARTOUT ?
 * ============================================================================
 *
 * C'est LE test qui compte pour cette correction, et voici pourquoi.
 *
 * En unifiant les règles, on a découvert que l'application offrait non pas deux
 * mais QUATRE façons différentes de changer son mot de passe, chacune avec ses
 * propres exigences — ou son absence d'exigences :
 *
 *   1. PasswordController::restore ......... maj + min + chiffre + 8  (strict)
 *   2. PasswordController::changePassword .. 8 caractères quelconques
 *   3. ResetPasswordController ............. min:4  (réinitialisation mobile)
 *   4. ProfileController::update ........... AUCUNE vérification
 *
 * Le point crucial à comprendre : verrouiller le chemin n°1 ne protégeait
 * STRICTEMENT RIEN, tant que le n°4 acceptait « a » comme mot de passe. Un
 * cadenas sur une porte ne sert à rien quand la fenêtre d'à côté reste ouverte.
 *
 * Une règle de sécurité appliquée sur certains chemins seulement n'est pas une
 * demi-sécurité : c'est une illusion de sécurité, et c'est pire, car elle donne
 * le sentiment d'être protégé.
 *
 * Ce fichier vérifie donc que les QUATRE chemins refusent le même mot de passe
 * faible. Si quelqu'un ajoute un jour un cinquième écran sans y penser, ce test
 * ne le détectera pas tout seul — mais il aura au moins documenté la règle et son
 * exigence : la politique s'applique PARTOUT, sans exception.
 */
class PasswordPolicyEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    private const ANCIEN = 'Ancien123';

    /** Un mot de passe que la politique doit refuser : pas de majuscule. */
    private const FAIBLE = 'abcdefgh';

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make(self::ANCIEN),
            'is_active' => 1,
            'first_activation' => 0,
        ], $attributes));
    }

    /** Vérifie que le mot de passe en base est resté l'ancien. */
    private function assertMotDePasseInchange(User $user): void
    {
        $user->refresh();

        $this->assertTrue(
            Hash::check(self::ANCIEN, $user->password),
            'Le mot de passe faible a été accepté : ce chemin échappe à la politique !'
        );
    }

    // ------------------------------------------------------------------------
    // CHEMIN 1 — Réinitialisation via le lien e-mail (PasswordController::restore)
    // ------------------------------------------------------------------------

    public function test_chemin_reinitialisation_refuse_un_mot_de_passe_faible(): void
    {
        $user = $this->makeUser();

        PasswordReset::create([
            'email' => $user->email,
            'token' => 'jeton-restore-' . uniqid(),
            'created_at' => Carbon::now(),
        ]);

        $this->post(route('backend.auth.restore'), [
            'token' => PasswordReset::where('email', $user->email)->first()->token,
            'password' => self::FAIBLE,
            'password_confirmation' => self::FAIBLE,
        ])->assertSessionHas('status', 'error');

        $this->assertMotDePasseInchange($user);
    }

    // ------------------------------------------------------------------------
    // CHEMIN 2 — Changement depuis l'écran dédié (PasswordController::changePassword)
    // ------------------------------------------------------------------------

    public function test_chemin_changement_refuse_un_mot_de_passe_faible(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.changePassword'), [
                'oldPassword' => self::ANCIEN,
                'password' => self::FAIBLE,
                'password_confirmation' => self::FAIBLE,
            ])
            ->assertSessionHasErrors('password');

        $this->assertMotDePasseInchange($user);
    }

    // ------------------------------------------------------------------------
    // CHEMIN 3 — Réinitialisation depuis l'application MOBILE (ResetPasswordController)
    //
    // C'était le maillon le plus faible : il acceptait 4 caractères, sans aucune
    // exigence de majuscule ni de chiffre.
    // ------------------------------------------------------------------------

    public function test_chemin_reinitialisation_mobile_refuse_un_mot_de_passe_faible(): void
    {
        Notification::fake();

        $user = $this->makeUser();
        $token = 'jeton-mobile-' . uniqid();

        PasswordReset::create([
            'email' => $user->email,
            'token' => $token,
            'created_at' => Carbon::now(),
        ]);

        $this->post(route('backend.users.password-reset'), [
            'token' => $token,
            'password' => self::FAIBLE,
            'password_confirmation' => self::FAIBLE,
        ])->assertSessionHasErrors('password');

        $this->assertMotDePasseInchange($user);

        // Le jeton n'a pas été consommé : l'utilisateur peut réessayer avec un
        // mot de passe conforme, sans avoir à redemander un lien.
        $this->assertDatabaseHas('password_resets', ['token' => $token]);
    }

    /** Contre-épreuve : avec un mot de passe conforme, ce même chemin fonctionne. */
    public function test_chemin_reinitialisation_mobile_accepte_un_mot_de_passe_conforme(): void
    {
        Notification::fake();

        $user = $this->makeUser();
        $token = 'jeton-mobile-ok-' . uniqid();

        PasswordReset::create([
            'email' => $user->email,
            'token' => $token,
            'created_at' => Carbon::now(),
        ]);

        $this->post(route('backend.users.password-reset'), [
            'token' => $token,
            'password' => 'Conforme123',
            'password_confirmation' => 'Conforme123',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('Conforme123', $user->password));
    }

    // ------------------------------------------------------------------------
    // CHEMIN 4 — Écran « Mon profil » (ProfileController::update)
    //
    // Celui-ci n'imposait RIEN du tout : « a » aurait été accepté.
    // ------------------------------------------------------------------------

    public function test_chemin_profil_refuse_un_mot_de_passe_faible(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), [
                // Champs obligatoires de l'écran, indépendants du mot de passe.
                'fullname' => 'Jean Dupont',
                'email' => $user->email,
                'phone' => '0700000000',
                'job' => 'Gestionnaire',

                'current_password' => self::ANCIEN,
                'password' => self::FAIBLE,
                'password_confirmation' => self::FAIBLE,
            ])
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', PasswordPolicy::MESSAGE);

        $this->assertMotDePasseInchange($user);
    }
}
