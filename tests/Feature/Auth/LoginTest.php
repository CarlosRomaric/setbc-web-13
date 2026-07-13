<?php

namespace Tests\Feature\Auth;

use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Test de caractérisation de Admin\LoginController::login().
 *
 * Fige le comportement ACTUEL avant extraction vers des services (T6).
 * Certains cas figent volontairement des BUGS : ils sont marqués « BUG figé »
 * et devront basculer au rouge le jour où on les corrigera (tranche T6.5).
 */
class LoginTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'secret123';

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make(self::PASSWORD),
            'is_active' => 1,
            'first_activation' => 0,
        ], $attributes));
    }

    /** Rôles = pivot maison role_user (pas Spatie). */
    private function giveRole(User $user, string $roleName): void
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attemptLogin(string $login, string $password = self::PASSWORD)
    {
        return $this->post(route('backend.auth.login'), [
            'login' => $login,
            'password' => $password,
        ]);
    }

    /**
     * assertAuthenticatedAs() est inutilisable ici : les id sont des UUID et la
     * comparaison stricte oppose un LazyUuidFromString à une chaîne.
     */
    private function assertLoggedInAs(User $user): void
    {
        $this->assertAuthenticated();
        $this->assertSame((string) $user->id, (string) auth()->id());
    }

    public function test_connexion_reussie_redirige_vers_le_dashboard(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->username)
            ->assertRedirect(route('backend.dashboard'));

        $this->assertLoggedInAs($user);
    }

    /**
     * Le champ « login » est polymorphe (CredentialsTrait) : numérique => phone,
     * email valide => email, sinon => username.
     */
    public function test_le_login_accepte_indifferemment_username_email_ou_telephone(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->email)->assertRedirect(route('backend.dashboard'));
        $this->assertLoggedInAs($user);
        auth()->logout();

        $this->attemptLogin($user->phone)->assertRedirect(route('backend.dashboard'));
        $this->assertLoggedInAs($user);
    }

    /**
     * first_activation est évalué AVANT toute règle de blocage : un utilisateur
     * en première activation est envoyé au changement de mot de passe même si
     * son compte est par ailleurs désactivé.
     */
    public function test_premiere_activation_redirige_vers_le_changement_de_mot_de_passe(): void
    {
        $user = $this->makeUser(['first_activation' => 1, 'is_active' => 0]);

        $this->attemptLogin($user->username)
            ->assertRedirect(route('backend.auth.changePassword'));

        $this->assertLoggedInAs($user);
    }

    public function test_cooperative_desactivee_refuse_la_connexion(): void
    {
        $coop = Agribusiness::factory()->create(['status' => 0]);
        $user = $this->makeUser(['agribusiness_id' => $coop->id]);

        $this->attemptLogin($user->username)
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', 'Votre compte a été désactivé, merci de vous renseigner auprès de votre coopérative.');

        $this->assertGuest();
    }

    public function test_compte_desactive_refuse_la_connexion(): void
    {
        $user = $this->makeUser(['is_active' => 0]);

        $this->attemptLogin($user->username)
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', 'Votre compte a été désactivé,  merci de vous renseigner auprès de votre coopérative');

        $this->assertGuest();
    }

    /**
     * BUG figé — accessDenied() est appelée SANS return (LoginController::login).
     *
     * Elle déconnecte bien l'utilisateur et flashe son message d'erreur (back()->with()
     * écrit en session dès sa construction), mais sa réponse est JETÉE : l'exécution
     * continue et c'est la redirection vers le dashboard qui est renvoyée.
     *
     * Conséquence en vrai : l'utilisateur est déconnecté, part vers le dashboard, que
     * le middleware « auth » renvoie vers le login — en consommant le flash au passage.
     * Il revient donc au login sans jamais voir le message.
     *
     * @dataProvider rolesInterdits
     */
    public function test_role_interdit_est_deconnecte_mais_redirige_vers_le_dashboard(string $role): void
    {
        $user = $this->makeUser();
        $this->giveRole($user, $role);

        $response = $this->attemptLogin($user->username);

        $this->assertGuest();

        // Le message est bien flashé...
        $response->assertSessionHas('status', 'error');
        $response->assertSessionHas('message', 'Echec de connexion, vous n\'êtes pas autoriser à vous connecter à cet espace.');

        // ...mais la réponse renvoyée est celle du dashboard, pas le retour au login.
        $response->assertRedirect(route('backend.dashboard'));
    }

    public function rolesInterdits(): array
    {
        return [
            'delegue' => ['DELEGUE'],
            'pisteur' => ['PISTEUR'],
            'partenaire' => ['PARTNER'],
        ];
    }

    public function test_identifiants_invalides_affichent_le_nombre_de_tentatives_restantes(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->username, 'mauvais-mot-de-passe')
            ->assertSessionHas('status', 'error');

        $this->assertGuest();

        // 5 tentatives autorisées, 1 consommée => il en reste 4.
        $this->assertStringContainsString('Il vous reste 4 tentatives', session('message'));
    }

    public function test_l_avant_derniere_tentative_est_annoncee_au_singulier(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 4; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        }

        $this->assertStringContainsString('Il vous reste une tentative', session('message'));
    }

    /**
     * Au 5e échec le quota est épuisé (5 - 5 = 0) : le message bascule sur
     * « dernière tentative », alors que c'est en réalité la requête SUIVANTE
     * qui sera bloquée.
     */
    public function test_la_derniere_tentative_avant_blocage_a_un_message_dedie(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        }

        $this->assertStringContainsString(
            'Ceci est votre dernière tentative',
            session('message')
        );
    }

    public function test_blocage_apres_cinq_tentatives_echouees(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        }

        // La 6e déclenche le lockout (ValidationException sur la clé « throttle »).
        $this->attemptLogin($user->username, 'mauvais-mot-de-passe')
            ->assertSessionHasErrors('throttle');
    }

    /**
     * BUG figé — le compteur de tentatives n'est PAS lié à l'utilisateur.
     *
     * ThrottlesLogins::throttleKey() fait $request->input($this->getUsername($request)),
     * mais getUsername() renvoie la VALEUR du champ login au lieu de son NOM
     * (chez Laravel, username() renvoie 'email'). La clé se réduit donc à '|<ip>'.
     * Résultat : les échecs de DEUX comptes distincts s'additionnent, et une même
     * IP bloque tout le monde.
     */
    public function test_le_compteur_de_tentatives_est_partage_entre_utilisateurs_differents(): void
    {
        $victime = $this->makeUser();
        $autre = $this->makeUser();

        // 5 échecs sur un PREMIER compte...
        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($autre->username, 'mauvais-mot-de-passe');
        }

        // ...bloquent un SECOND compte, pourtant jamais visé, avec le bon mot de passe.
        $this->attemptLogin($victime->username)
            ->assertSessionHasErrors('throttle');

        $this->assertGuest();
    }

    public function test_une_connexion_reussie_remet_le_compteur_a_zero(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 4; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        }

        $this->attemptLogin($user->username)->assertRedirect(route('backend.dashboard'));
        auth()->logout();

        // Compteur purgé : on repart de 5 tentatives, donc 4 restantes après un échec.
        $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        $this->assertStringContainsString('Il vous reste 4 tentatives', session('message'));
    }
}
