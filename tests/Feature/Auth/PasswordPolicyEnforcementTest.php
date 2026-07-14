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
 *  OÙ LA POLITIQUE DE MOT DE PASSE S'APPLIQUE-T-ELLE — ET OÙ PAS ?
 * ============================================================================
 *
 * En cherchant à unifier deux règles qui se contredisaient, on a fini par en
 * trouver SEPT. L'application offre sept façons de fixer un mot de passe, et
 * chacune avait sa propre idée de ce qu'est un bon mot de passe :
 *
 *   CÔTÉ WEB — la politique s'applique (c'est ce que ce fichier vérifie)
 *     1. PasswordController::restore ......... lien reçu par e-mail
 *     2. PasswordController::changePassword .. écran dédié (imposé à la 1re connexion)
 *     3. ResetPasswordController ............. route sans appelant, durcie par principe
 *     4. ProfileController::update ........... écran « Mon profil »
 *
 *   CÔTÉ WEB — conforme, mais avec sa propre copie du code (à mutualiser)
 *     5. UserController::update_password ..... écran « Accès » (users/acces)
 *
 *   CÔTÉ MOBILE — VOLONTAIREMENT LAISSÉ PERMISSIF (min:4)
 *     6. API api/v1/password/change .......... changement depuis l'appli mobile
 *     7. API api/v1/password/reset ........... réinitialisation depuis l'appli mobile
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LE MOBILE EST-IL ÉPARGNÉ ? CE N'EST PAS UN OUBLI.
 * ----------------------------------------------------------------------------
 *
 * C'est une décision assumée. L'application mobile applique ses propres contrôles
 * de saisie côté client. Si le serveur devenait plus strict qu'elle, l'agent sur
 * le terrain verrait son formulaire accepter le mot de passe, puis le serveur le
 * rejeter sans qu'il comprenne pourquoi — et sans support à portée de main.
 *
 * Le serveur et l'application doivent donc durcir leurs règles EN MÊME TEMPS.
 * En attendant, l'exception est explicite, et le dernier test de ce fichier la
 * VERROUILLE : durcir l'API sans y penser le fera passer au rouge.
 *
 * ----------------------------------------------------------------------------
 *  LA LEÇON, ET L'ERREUR QU'ELLE A COÛTÉE
 * ----------------------------------------------------------------------------
 *
 * Une règle de sécurité appliquée sur certains chemins seulement n'est pas une
 * demi-sécurité : c'est une ILLUSION de sécurité, car elle rassure sans protéger.
 * Verrouiller le chemin n°1 ne servait à rien tant que le n°4 acceptait « a ».
 *
 * Et l'erreur, justement : ce fichier a d'abord été écrit en affirmant couvrir
 * « les 4 chemins, partout, sans exception » — alors que trois autres existaient,
 * jamais vérifiés. La règle avait été lue dans le code ; ses appelants, eux,
 * n'avaient pas été tracés. Un test qui ment sur sa propre couverture est plus
 * dangereux qu'un test absent.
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
    // CHEMIN 3 — ResetPasswordController (POST password-reset)
    //
    // ⚠️ Cette route n'a AUCUN APPELANT : aucun formulaire, aucun JavaScript ne
    // poste vers elle. Le formulaire de réinitialisation affiché au clic sur le
    // lien e-mail poste, lui, vers « backend.auth.restore » (chemin 1).
    //
    // On l'a d'abord prise, à tort, pour le parcours de l'application mobile —
    // c'est en réalité l'API (api/v1/password/*) qui le sert. Elle a quand même
    // été durcie : une route sans appelant reste une route JOIGNABLE. Qui possède
    // un jeton valide peut lui poster directement un mot de passe de 4 caractères.
    // Qu'aucun formulaire ne l'utilise ne la rend pas inoffensive — juste invisible.
    //
    // À terme, elle mériterait d'être supprimée purement et simplement.
    // ------------------------------------------------------------------------

    public function test_chemin_route_sans_appelant_refuse_un_mot_de_passe_faible(): void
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
    public function test_chemin_route_sans_appelant_accepte_un_mot_de_passe_conforme(): void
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

    // ------------------------------------------------------------------------
    // L'EXCEPTION MOBILE — verrouillée, pour qu'on ne la « corrige » pas par
    // mégarde en croyant réparer un oubli.
    // ------------------------------------------------------------------------

    /**
     * Les deux endpoints de l'API mobile restent VOLONTAIREMENT permissifs (min:4).
     *
     * Ce test peut surprendre : il vérifie qu'une règle est FAIBLE. C'est bien son
     * but. Sans lui, le prochain développeur qui tomberait sur « min:4 » y verrait
     * un oubli, le durcirait de bonne foi... et bloquerait les agents de terrain,
     * dont l'application mobile applique encore ses propres règles côté client.
     *
     * Ce test est donc un GARDE-FOU DE DÉCISION, pas un garde-fou technique : en
     * devenant rouge, il oblige à venir lire le pourquoi avant de changer quoi que
     * ce soit. Le jour où le mobile durcira ses règles, on durcira l'API et on
     * supprimera ce test — sciemment, et pas par accident.
     *
     * On inspecte les règles de validation plutôt que d'appeler l'API : cela évite
     * de monter toute l'authentification Passport pour vérifier une décision.
     */
    public function test_l_api_mobile_reste_volontairement_permissive(): void
    {
        $change = (new \App\Http\Requests\Password\ChangePasswordRequest())->rules();
        $reset = (new \App\Http\Requests\Password\NewPasswordRequest())->rules();

        // Toujours min:4, et surtout AUCUNE règle StrongPassword.
        $this->assertSame('required|string|min:4', $change['new_password']);
        $this->assertSame('required|string|min:4', $reset['password']);

        $this->assertStringNotContainsString(
            'StrongPassword',
            json_encode([$change, $reset]),
            "L'API mobile vient d'être durcie. Si c'est volontaire ET coordonné avec "
            . "l'équipe mobile, supprimez ce test. Sinon, vous allez bloquer des agents "
            . "sur le terrain : lisez le commentaire de ChangePasswordRequest."
        );
    }
}
