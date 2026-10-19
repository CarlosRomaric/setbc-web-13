<?php

namespace Tests\Feature\DelegueSave;

use App\Models\Agribusiness;
use App\Models\DelegueSave;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE « 225 » DEVANT L'IDENTIFIANT PUSH D'UN DÉLÉGUÉ
 * ============================================================================
 *
 * users.username_panelys est le compte PUSH du délégué : il part comme
 * senderNumber à chaque transfert. Le format attendu est « 225 » + les 10
 * chiffres du numéro (2250701020304).
 *
 * Quand PUSH valide un délégué, il rappelle POST /api/v1/create-delegue avec
 * un username... tantôt avec le 225, tantôt sans. Avant ce correctif, la
 * valeur était enregistrée telle quelle : une partie des délégués se
 * retrouvait sans 225. L'action Nova « ValidateDelegue » faisait pire : elle
 * recopiait le téléphone de la demande, qui n'a JAMAIS le 225.
 *
 * Ce fichier vérifie :
 *   1. la règle de mise au format, cas par cas ;
 *   2. que l'API ajoute bien le 225 quand PUSH l'oublie, et ne le double pas
 *      quand il est déjà là ;
 *   3. que le contrôle de doublon reconnaît un délégué enregistré sous
 *      l'ancienne forme (sans 225) ;
 *   4. que le tableau des demandes voit « validé » un délégué quelle que soit
 *      la forme stockée.
 *
 * Les numéros sont synthétiques. SMS et e-mail sont simulés : rien ne sort.
 */
class UsernamePanelysIndicatifTest extends TestCase
{
    use DatabaseTransactions;

    private Agribusiness $cooperative;

    protected function setUp(): void
    {
        parent::setUp();

        // Ni SMS ni e-mail réels pendant les tests.
        Http::fake();
        Mail::fake();

        $this->cooperative = Agribusiness::factory()
            ->forDelegation(Delegation::factory()->create())
            ->create();

        // createDelegue attache le rôle DELEGUE au compte créé.
        Role::firstOrCreate(['name' => 'DELEGUE']);
    }

    // ------------------------------------------------------------------------
    // 1. LA RÈGLE DE MISE AU FORMAT
    // ------------------------------------------------------------------------

    public function test_un_numero_national_recoit_le_225(): void
    {
        $this->assertSame('2250701020304', User::usernamePanelysAvecIndicatif('0701020304'));
    }

    public function test_un_numero_deja_prefixe_nest_pas_double(): void
    {
        $this->assertSame('2250701020304', User::usernamePanelysAvecIndicatif('2250701020304'));
    }

    /** Espaces et « + » sont retirés avant le contrôle de longueur. */
    public function test_les_separateurs_et_le_plus_sont_ignores(): void
    {
        $this->assertSame('2250701020304', User::usernamePanelysAvecIndicatif('+225 07 01 02 03 04'));
        $this->assertSame('2250701020304', User::usernamePanelysAvecIndicatif('07 01 02 03 04'));
    }

    /**
     * ⚠️ On ne devine pas. Un numéro de longueur inattendue est rendu tel quel :
     * lui coller un 225 fabriquerait un identifiant PUSH qui n'existe pas.
     */
    public function test_une_valeur_inattendue_est_rendue_telle_quelle(): void
    {
        $this->assertSame('12345', User::usernamePanelysAvecIndicatif('12345'));
        $this->assertNull(User::usernamePanelysAvecIndicatif(null));
    }

    // ------------------------------------------------------------------------
    // 2. L'API APPELÉE PAR PUSH
    // ------------------------------------------------------------------------

    /** LE BUG : PUSH envoie le numéro sans 225, on doit l'ajouter. */
    public function test_create_delegue_ajoute_le_225_quand_push_l_oublie(): void
    {
        $this->demande('0701020304');

        $this->appelPush('create-delegue', ['username' => '0701020304'])->assertOk();

        $this->assertSame(
            '2250701020304',
            User::where('phone', '0701020304')->value('username_panelys')
        );
    }

    public function test_create_delegue_garde_le_225_quand_push_l_envoie(): void
    {
        $this->demande('0701020305');

        $this->appelPush('create-delegue', ['username' => '2250701020305'])->assertOk();

        $this->assertSame(
            '2250701020305',
            User::where('phone', '0701020305')->value('username_panelys')
        );
    }

    /**
     * ⚠️ Un délégué enregistré AVANT le correctif, sans 225, ne doit pas être
     * créé une seconde fois quand PUSH renvoie son numéro avec le 225.
     */
    public function test_create_delegue_refuse_un_doublon_enregistre_sans_225(): void
    {
        $this->demande('0701020306');
        User::factory()->create(['type' => 'DELEGUE', 'username_panelys' => '0701020306']);

        $this->appelPush('create-delegue', ['username' => '2250701020306'])->assertStatus(400);

        $this->assertSame(1, User::where('username_panelys', 'like', '%0701020306')->count());
    }

    public function test_update_delegue_ajoute_le_225_quand_push_l_oublie(): void
    {
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => '0701020307',
            'username_panelys' => null,
        ]);

        $this->appelPush('update-delegue', ['phone' => '0701020307', 'username' => '0701020307'])->assertOk();

        $this->assertSame('2250701020307', $delegue->fresh()->username_panelys);
    }

    // ------------------------------------------------------------------------
    // 3. LE STATUT AFFICHÉ DANS LE TABLEAU DES DEMANDES
    // ------------------------------------------------------------------------

    /**
     * La demande garde le numéro SANS 225. Le tableau doit reconnaître le
     * délégué créé sous les deux formes : sinon, une fois le correctif en place,
     * tous les nouveaux délégués resteraient affichés « en attente de PUSH ».
     */
    public function test_le_delegue_est_reconnu_sous_les_deux_formes(): void
    {
        User::factory()->create(['type' => 'DELEGUE', 'username_panelys' => '2250701020308']);
        User::factory()->create(['type' => 'DELEGUE', 'username_panelys' => '0701020309']);

        $this->assertTrue(User::existeAvecUsernamePanelys('0701020308'));
        $this->assertTrue(User::existeAvecUsernamePanelys('0701020309'));
        $this->assertFalse(User::existeAvecUsernamePanelys('0701020310'));
        $this->assertFalse(User::existeAvecUsernamePanelys(''));
    }

    // ------------------------------------------------------------------------
    // OUTILS
    // ------------------------------------------------------------------------

    /** Une demande de création de délégué, telle que l'écrit CreateDelegueSave. */
    private function demande(string $telephone): DelegueSave
    {
        $demande = new DelegueSave();
        $demande->reference = 'AX' . substr($telephone, -4);
        $demande->lastname = 'Test';
        $demande->firstname = 'Delegue';
        $demande->email = 'delegue' . $telephone . '@example.test';
        $demande->phone = $telephone;
        $demande->username = $telephone; // toujours SANS 225
        $demande->status = 1;
        $demande->agribusiness_id = $this->cooperative->id;
        $demande->save();

        return $demande;
    }

    /** Appel de l'API par PUSH : un compte portant le rôle PARTNER. */
    private function appelPush(string $route, array $donnees)
    {
        $partenaire = User::factory()->create(['type' => 'AUTRES']);
        DB::table('role_user')->insert([
            'role_id' => Role::firstOrCreate(['name' => 'PARTNER'])->id,
            'user_id' => $partenaire->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Passport::actingAs($partenaire);

        return $this->postJson('/api/v1/' . $route, $donnees);
    }
}
