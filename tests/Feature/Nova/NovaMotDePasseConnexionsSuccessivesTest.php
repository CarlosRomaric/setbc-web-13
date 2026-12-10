<?php

namespace Tests\Feature\Nova;

use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Laravel\Nova\Nova;
use Tests\TestCase;

/**
 * ============================================================================
 *  MOT DE PASSE CHANGÉ DANS NOVA : LA 2e CONNEXION EST-ELLE REFUSÉE ?
 * ============================================================================
 *
 * Anomalie remontée : un agent du support change le mot de passe d'un compte
 * dans Nova. L'utilisateur se connecte une première fois sans souci, puis, à la
 * connexion suivante, on lui répond « mot de passe incorrect ».
 *
 * Ce test rejoue le parcours COMPLET, par les vraies routes :
 *
 *   1. le support enregistre la fiche Nova (`PUT /nova-api/users/{id}`) avec
 *      un nouveau mot de passe, en renvoyant TOUS les champs que le navigateur
 *      envoie réellement (Remember Token, First Activation, Is Active…) ;
 *   2. l'utilisateur se connecte, se déconnecte, se reconnecte — sur le site
 *      ET sur l'application mobile ;
 *   3. à chaque étape on relit l'EMPREINTE (le hachage) du mot de passe en
 *      base : si quelque chose la réécrit entre deux connexions, on le voit.
 *
 * Pourquoi relire l'empreinte et pas seulement la réponse HTTP ? Parce que la
 * question n'est pas « la connexion marche-t-elle ? » mais « QUI touche au mot
 * de passe entre la 1re et la 2e connexion ? ». L'empreinte est le témoin.
 */
class NovaMotDePasseConnexionsSuccessivesTest extends TestCase
{
    use DatabaseTransactions;

    private const ANCIEN = 'AncienMdp2025';
    private const NOUVEAU = 'NouveauMdp2026';

    private User $agent;

    private Agribusiness $cooperative;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->create(['type' => 'AUTRES']);
        $this->cooperative = Agribusiness::factory()->create(['status' => 1]);

        // Voir NovaEnregistrementCooperativeTest : la porte « viewNova » est
        // redéfinie à chaque requête, on s'inscrit donc sur le même événement.
        Nova::serving(function () {
            Gate::define('viewNova', fn () => true);
        });
        // Ces tests portent sur les ressources Nova, pas sur le second facteur
        // (couvert par NovaTwoFactorTest).
        config(['two_factor.nova_enabled' => false]);
    }

    /** Un compte réaliste : actif, déjà activé, rattaché à la coopérative. */
    private function compte(string $type, array $plus = []): User
    {
        return User::factory()->create(array_merge([
            'type' => $type,
            'agribusiness_id' => $this->cooperative->id,
            'password' => Hash::make(self::ANCIEN),
            'is_active' => 1,
            'first_activation' => 0,
            'remember_token' => 'jeton-de-depart',
        ], $plus));
    }

    private function donnerRole(User $user, string $role): void
    {
        DB::table('role_user')->insert([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Le formulaire Nova tel que le navigateur l'envoie : TOUS les champs de la
     * fiche, avec leur valeur actuelle, plus le mot de passe saisi.
     */
    private function enregistrerDansNova(User $compte, ?string $motDePasse)
    {
        $compte = $compte->fresh();

        return $this->actingAs($this->agent)->putJson('/nova-api/users/' . trim($compte->id), [
            'reference' => $compte->reference,
            'lastname' => $compte->lastname,
            'firstname' => $compte->firstname,
            'username' => $compte->username,
            'username_panelys' => $compte->username_panelys,
            'phone' => $compte->phone,
            'other_phone' => $compte->other_phone,
            'email' => $compte->email,
            'password' => $motDePasse ?? '',
            'type' => $compte->type,
            'remember_token' => $compte->remember_token,
            'agribusiness' => trim((string) $compte->agribusiness_id),
            'delegation' => '',
            'idSetbcDelegue' => $compte->idSetbcDelegue,
            'departement' => $compte->departement,
            'is_active' => (bool) $compte->is_active,
            'first_activation' => (bool) $compte->first_activation,
        ]);
    }

    private function connexionSite(string $login, string $motDePasse)
    {
        return $this->post(route('backend.auth.login'), [
            'login' => $login,
            'password' => $motDePasse,
        ]);
    }

    private function connexionMobile(string $login, string $motDePasse)
    {
        return $this->withHeader('version-app', 'V 1.17.0')
            ->postJson('/api/v1/login', [
                'login' => $login,
                'password' => $motDePasse,
            ]);
    }

    /** L'empreinte telle qu'elle est en base à l'instant T. */
    private function empreinte(User $compte): string
    {
        return (string) DB::table('users')->where('id', $compte->id)->value('password');
    }

    /** Remet l'application dans l'état « personne n'est connecté ». */
    private function deconnecter(): void
    {
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    // ------------------------------------------------------------- le site web

    /** @test */
    public function cas1_site_web_deux_connexions_successives_apres_changement_nova()
    {
        $compte = $this->compte('COOPERATIVE');

        $this->enregistrerDansNova($compte, self::NOUVEAU)->assertOk();
        $this->deconnecter();
        $apresNova = $this->empreinte($compte);
        $this->assertTrue(Hash::check(self::NOUVEAU, $apresNova), 'Nova n\'a pas enregistré le nouveau mot de passe.');

        // 1re connexion
        $this->connexionSite($compte->username, self::NOUVEAU)->assertRedirect(route('backend.dashboard'));
        $this->get(route('backend.dashboard'));
        $this->assertSame($apresNova, $this->empreinte($compte), 'L\'empreinte a changé pendant la 1re connexion.');
        $this->deconnecter();

        // 2e connexion
        $this->connexionSite($compte->username, self::NOUVEAU)->assertRedirect(route('backend.dashboard'));
        $this->assertSame($apresNova, $this->empreinte($compte), 'L\'empreinte a changé pendant la 2e connexion.');
    }

    /** @test */
    public function cas2_site_web_avec_se_souvenir_de_moi()
    {
        $compte = $this->compte('COOPERATIVE');

        $this->enregistrerDansNova($compte, self::NOUVEAU)->assertOk();
        $this->deconnecter();
        $apresNova = $this->empreinte($compte);

        $this->post(route('backend.auth.login'), [
            'login' => $compte->username, 'password' => self::NOUVEAU, 'remember_me' => 'on',
        ])->assertRedirect(route('backend.dashboard'));
        $this->deconnecter();

        $this->connexionSite($compte->username, self::NOUVEAU)->assertRedirect(route('backend.dashboard'));
        $this->assertSame($apresNova, $this->empreinte($compte));
    }

    // -------------------------------------------------------- l'application mobile

    /** @test */
    public function cas3_mobile_deux_connexions_successives_apres_changement_nova()
    {
        // La connexion mobile fabrique un vrai jeton Passport : il faut un
        // « client d'accès personnel » en base. La base de test n'en a pas ;
        // on le crée DANS la transaction, il disparaît à la fin du test.
        app(\Laravel\Passport\ClientRepository::class)
            ->createPersonalAccessClient(null, 'Client de test', 'http://localhost');

        $compte = $this->compte('DELEGUE');
        $this->donnerRole($compte, 'DELEGUE');

        $this->enregistrerDansNova($compte, self::NOUVEAU)->assertOk();
        $this->deconnecter();
        $apresNova = $this->empreinte($compte);

        $this->connexionMobile($compte->username, self::NOUVEAU)->assertOk();
        $this->deconnecter();
        $this->assertSame($apresNova, $this->empreinte($compte));

        $this->connexionMobile($compte->username, self::NOUVEAU)->assertOk();
        $this->assertSame($apresNova, $this->empreinte($compte));
    }

    // ------------------------------------------------- un 2e passage dans Nova

    /**
     * Cas très courant au support : on rouvre la fiche pour corriger autre
     * chose (téléphone, coopérative…) SANS retaper le mot de passe. Nova ne
     * doit pas toucher au mot de passe quand le champ est vide.
     *
     * @test
     */
    public function cas4_reenregistrer_la_fiche_sans_mot_de_passe_ne_touche_pas_au_mot_de_passe()
    {
        $compte = $this->compte('COOPERATIVE');

        $this->enregistrerDansNova($compte, self::NOUVEAU)->assertOk();
        $apresNova = $this->empreinte($compte);

        $this->enregistrerDansNova($compte, null)->assertOk();
        $this->deconnecter();

        $this->assertSame($apresNova, $this->empreinte($compte));
        $this->connexionSite($compte->username, self::NOUVEAU)->assertRedirect(route('backend.dashboard'));
    }

    // ------------------------------- mot de passe provisoire = numéro de téléphone

    /**
     * Convention du support : remettre le TÉLÉPHONE comme mot de passe. Le
     * tableau de bord (DashboardController) détecte alors un mot de passe
     * « provisoire » et renvoie vers le changement obligatoire. L'utilisateur
     * a l'impression d'être « entré » la 1re fois ; s'il valide un nouveau mot
     * de passe sur cet écran, l'ANCIEN (celui du support) ne marche plus.
     *
     * @test
     */
    public function cas6_mot_de_passe_egal_au_telephone_force_un_changement_a_la_premiere_connexion()
    {
        $compte = $this->compte('COOPERATIVE', ['phone' => '07' . random_int(10000000, 99999999)]);

        $this->enregistrerDansNova($compte, $compte->phone)->assertOk();
        $this->deconnecter();

        // 1re connexion : acceptée…
        $this->connexionSite($compte->username, $compte->phone)->assertRedirect(route('backend.dashboard'));
        // …mais le tableau de bord renvoie vers le changement obligatoire. On
        // ne l'appelle pas (il exige la permission « TABLEAU DE BORD », gérée en
        // base) : on vérifie la condition EXACTE qu'il applique
        // (DashboardController : Hash::check(phone, password)).
        $this->assertTrue(Hash::check($compte->phone, $this->empreinte($compte)));

        // L'utilisateur choisit un nouveau mot de passe conforme à la politique.
        $this->post(route('backend.auth.changePassword'), [
            'oldPassword' => $compte->phone,
            'password' => 'Choisi2026x',
            'password_confirmation' => 'Choisi2026x',
        ]);

        $this->deconnecter();

        // 2e connexion avec le mot de passe donné par le support : REFUSÉE.
        $this->connexionSite($compte->username, $compte->phone)->assertSessionHas('status', 'error');
        $this->assertGuest();
    }

    // -------------------------------------- la date du changement de mot de passe

    /**
     * 🐞 CORRIGÉ : Nova ne datait pas le changement. Le compte gardait sa date
     * de création (« 2023-01-01 »), que l'application mobile prend pour un mot
     * de passe ancien à faire changer.
     *
     * @test
     */
    public function cas7_nova_date_le_changement_de_mot_de_passe()
    {
        $compte = $this->compte('DELEGUE', ['last_password_change_date' => '2023-01-01 00:00:00']);

        $this->enregistrerDansNova($compte, self::NOUVEAU)->assertOk();

        $date = \Carbon\Carbon::parse($compte->fresh()->last_password_change_date);
        $this->assertTrue($date->greaterThan(now()->subMinutes(5)), "Date non mise à jour : {$date}");
    }

    /**
     * Le pendant de cas7 : rouvrir la fiche SANS mot de passe ne doit PAS
     * faire croire à un changement.
     *
     * @test
     */
    public function cas8_nova_sans_mot_de_passe_ne_change_pas_la_date()
    {
        $compte = $this->compte('DELEGUE', ['last_password_change_date' => '2023-01-01 00:00:00']);

        $this->enregistrerDansNova($compte, null)->assertOk();

        $this->assertSame(
            '2023-01-01',
            \Carbon\Carbon::parse($compte->fresh()->last_password_change_date)->toDateString()
        );
    }

    /**
     * L'écran « changer son mot de passe » du site date lui aussi le
     * changement, et prévient que l'ancien mot de passe ne marche plus.
     *
     * @test
     */
    public function cas9_l_ecran_de_changement_date_le_changement_et_previent()
    {
        $compte = $this->compte('COOPERATIVE', ['last_password_change_date' => '2023-01-01 00:00:00']);

        $this->connexionSite($compte->username, self::ANCIEN)->assertRedirect(route('backend.dashboard'));

        $this->post(route('backend.changePassword'), [
            'oldPassword' => self::ANCIEN,
            'password' => 'Choisi2026x',
            'password_confirmation' => 'Choisi2026x',
        ])->assertSessionHas('success', fn ($message) => str_contains($message, "l'ancien ne fonctionne plus"));

        $date = \Carbon\Carbon::parse($compte->fresh()->last_password_change_date);
        $this->assertTrue($date->greaterThan(now()->subMinutes(5)), "Date non mise à jour : {$date}");
    }

    // ------------------------------------------ deux comptes, un même téléphone

    /**
     * users.phone n'est PAS unique. Quand l'utilisateur tape son TÉLÉPHONE
     * (CredentialsTrait : identifiant numérique => colonne phone), Laravel prend
     * le PREMIER compte trouvé avec ce numéro, sans ORDER BY. Si le support a
     * changé le mot de passe de l'AUTRE compte, la connexion par téléphone échoue
     * alors que la connexion par nom d'utilisateur réussit.
     *
     * @test
     */
    public function cas5_telephone_partage_par_deux_comptes()
    {
        $telephone = '07' . random_int(10000000, 99999999);

        $premier = $this->compte('COOPERATIVE', ['phone' => $telephone]);
        $second = $this->compte('COOPERATIVE', ['phone' => $telephone]);

        // Lequel des deux la base renvoie-t-elle en premier pour ce numéro ?
        $renvoye = (string) DB::table('users')->where('phone', $telephone)->value('id');
        $autre = $renvoye === (string) $premier->id ? $second : $premier;

        // Le support change le mot de passe de celui qui N'EST PAS renvoyé.
        $this->enregistrerDansNova($autre, self::NOUVEAU)->assertOk();
        $this->deconnecter();

        // Par nom d'utilisateur : ça marche.
        $this->connexionSite($autre->username, self::NOUVEAU)->assertRedirect(route('backend.dashboard'));
        $this->deconnecter();

        // Par téléphone : refusé, avec le message « Echec de connexion ».
        $this->connexionSite($telephone, self::NOUVEAU)->assertSessionHas('status', 'error');
        $this->assertGuest();
    }
}
