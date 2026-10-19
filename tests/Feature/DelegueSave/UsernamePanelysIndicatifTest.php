<?php

namespace Tests\Feature\DelegueSave;

use App\Http\Livewire\DelegueSave\DelegueSaveTable;
use App\Models\Agribusiness;
use App\Models\DelegueSave;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\User;
use App\Nova\Actions\ValidateDelegue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Nova\Fields\ActionFields;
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

    /**
     * Le statut ne regarde que les comptes DÉLÉGUÉ : des numéros sont partagés
     * avec des comptes coopérative (cf. RegulariserUsernamePanelys). Un tel
     * compte ne doit pas faire afficher « Délégué validé ».
     */
    public function test_un_compte_cooperative_ne_fait_pas_croire_a_un_delegue(): void
    {
        User::factory()->create(['type' => 'COOPERATIVE', 'username_panelys' => '2250701020313']);

        $this->assertTrue(User::existeAvecUsernamePanelys('0701020313'));
        $this->assertFalse(User::existeAvecUsernamePanelys('0701020313', 'DELEGUE'));
    }

    /**
     * Coquille corrigée ($satus) : une demande refusée apparaissait dans
     * l'export avec le statut de la ligne PRÉCÉDENTE.
     */
    public function test_l_export_affiche_refuse_pour_une_demande_refusee(): void
    {
        $this->demande('0701020314', 1);
        $this->demande('0701020315', 3);

        $this->actingAs(User::factory()->coop($this->cooperative)->create());

        $statuts = collect((new DelegueSaveTable())->getForDataExcel())
            ->pluck('statut', 'Contact');

        $this->assertSame('Validation PUSH en attente', $statuts['0701020314']);
        $this->assertSame('Création de compte refusé', $statuts['0701020315']);
    }

    // ------------------------------------------------------------------------
    // 4. LES CORRECTIFS DE LA REVUE DE CODE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ RÉGRESSION ÉVITÉE : un délégué enregistré sans 225 doit pouvoir être
     * corrigé par update-delegue. Le contrôle de doublon le trouvait LUI-MÊME
     * sous l'ancienne forme et refusait la mise à jour.
     */
    public function test_update_delegue_corrige_un_delegue_enregistre_sans_225(): void
    {
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => '0701020311',
            'username_panelys' => '0701020311',
        ]);

        $this->appelPush('update-delegue', ['phone' => '0701020311', 'username' => '2250701020311'])->assertOk();

        $this->assertSame('2250701020311', $delegue->fresh()->username_panelys);
    }

    /** L'exclusion ne vise que le compte mis à jour : le numéro d'un AUTRE reste refusé. */
    public function test_update_delegue_refuse_toujours_le_numero_d_un_autre(): void
    {
        User::factory()->create(['type' => 'DELEGUE', 'username_panelys' => '2250701020316']);
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => '0701020317',
            'username_panelys' => null,
        ]);

        $this->appelPush('update-delegue', ['phone' => '0701020317', 'username' => '0701020316'])->assertStatus(400);

        $this->assertNull($delegue->fresh()->username_panelys);
    }

    /** Un numéro reçu avec « + » et espaces retrouve quand même sa demande. */
    public function test_create_delegue_retrouve_la_demande_avec_plus_et_espaces(): void
    {
        $this->demande('0701020312');

        $this->appelPush('create-delegue', ['username' => '+225 07 01 02 03 12'])->assertOk();

        $this->assertSame(
            '2250701020312',
            User::where('phone', '0701020312')->value('username_panelys')
        );
    }

    /** L'action Nova ajoute elle aussi le 225 (elle ne l'ajoutait JAMAIS). */
    public function test_l_action_nova_cree_le_delegue_avec_le_225(): void
    {
        $demande = $this->demande('0701020318');

        (new ValidateDelegue())->handle(new ActionFields(collect(), collect()), collect([$demande]));

        $this->assertSame(
            '2250701020318',
            User::where('phone', '0701020318')->value('username_panelys')
        );
        $this->assertSame(2, (int) $demande->fresh()->status);
    }

    /**
     * ⚠️ GARDE ANTI-DOUBLON : si PUSH a déjà créé le délégué par l'API, l'action
     * Nova ne crée pas un second compte sur le même identifiant PUSH.
     */
    public function test_l_action_nova_ne_cree_pas_de_doublon(): void
    {
        $demande = $this->demande('0701020319');
        $this->appelPush('create-delegue', ['username' => '2250701020319'])->assertOk();

        // La demande est passée à 2 ; on simule quand même le cas d'une
        // demande restée à 1 pour vérifier que l'existence du compte suffit.
        $demande->forceFill(['status' => 1])->save();

        $retour = (new ValidateDelegue())->handle(new ActionFields(collect(), collect()), collect([$demande]));

        $this->assertSame(1, User::where('username_panelys', '2250701020319')->count());
        $this->assertArrayHasKey('danger', $retour);
    }

    // ------------------------------------------------------------------------
    // 5. SECONDE REVUE : PARAMÈTRES MANQUANTS ET DEMANDES HOMONYMES
    // ------------------------------------------------------------------------

    /**
     * ⚠️ Sans username, update-delegue écrivait NULL : le délégué perdait son
     * compte PUSH, et ses transferts partaient sans senderNumber.
     */
    public function test_update_delegue_sans_username_ne_touche_a_rien(): void
    {
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => '0701020320',
            'username_panelys' => '2250701020320',
        ]);

        $this->appelPush('update-delegue', ['phone' => '0701020320'])->assertStatus(400);

        $this->assertSame('2250701020320', $delegue->fresh()->username_panelys);
    }

    /** Sans phone, la recherche devenait « phone IS NULL » : un compte au hasard. */
    public function test_update_delegue_sans_phone_est_refuse(): void
    {
        // Un compte sans téléphone (ADG, magasinier...) : c'est lui que
        // « phone IS NULL » aurait modifié.
        $sansTelephone = User::factory()->create(['type' => 'ADG', 'phone' => null, 'username_panelys' => null]);

        $this->appelPush('update-delegue', ['username' => '0701020321'])->assertStatus(400);

        $this->assertNull($sansTelephone->fresh()->username_panelys);
        $this->assertFalse(User::existeAvecUsernamePanelys('0701020321'));
    }

    /**
     * Deux demandes pour le même numéro : une en attente de PUSH (la vraie) et
     * une refusée, plus récente. create-delegue doit valider la demande en
     * attente, avec SES données, et laisser la refusée telle quelle.
     */
    public function test_create_delegue_choisit_la_demande_en_attente(): void
    {
        $enAttente = $this->demande('0701020322', 1);
        $enAttente->forceFill(['reference' => 'AX-ATTENTE', 'created_at' => now()->subDay()])->save();

        $refusee = $this->demande('0701020322', 3);
        $refusee->forceFill(['reference' => 'AX-REFUSEE', 'created_at' => now()])->save();

        $this->appelPush('create-delegue', ['username' => '0701020322'])->assertOk();

        $this->assertSame('AX-ATTENTE', User::where('username_panelys', '2250701020322')->value('reference'));
        $this->assertSame(2, (int) $enAttente->fresh()->status);
        $this->assertSame(3, (int) $refusee->fresh()->status);
    }

    /**
     * L'action Nova travaille sur la demande SÉLECTIONNÉE, pas sur « la
     * première demande portant ce numéro ».
     */
    public function test_l_action_nova_valide_la_demande_selectionnee(): void
    {
        $refusee = $this->demande('0701020323', 3);
        $refusee->forceFill(['reference' => 'AX-REFUSEE', 'created_at' => now()->subDay()])->save();

        $selectionnee = $this->demande('0701020323', 1);
        $selectionnee->forceFill(['reference' => 'AX-SELECTION', 'created_at' => now()])->save();

        (new ValidateDelegue())->handle(new ActionFields(collect(), collect()), collect([$selectionnee]));

        $this->assertSame('AX-SELECTION', User::where('username_panelys', '2250701020323')->value('reference'));
        $this->assertSame(2, (int) $selectionnee->fresh()->status);
        $this->assertSame(3, (int) $refusee->fresh()->status);
    }

    // ------------------------------------------------------------------------
    // 6. ACCÈS CONCURRENTS, MESSAGE NOVA, ANCIENNE RÈGLE DE RECHERCHE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ CE QUE LE VERROU CHANGE : l'action relit la demande en base, sous
     * verrou, au lieu de faire confiance à la copie en mémoire. Ici, la copie
     * de Nova dit « status 1 » alors que l'API vient de passer la demande à 2 :
     * l'action doit voir le 2 et ne rien créer.
     */
    public function test_l_action_nova_relit_la_demande_en_base(): void
    {
        $copieNova = $this->demande('0701020324', 1);

        DelegueSave::whereKey($copieNova->getKey())->update(['status' => 2]);

        $retour = (new ValidateDelegue())->handle(new ActionFields(collect(), collect()), collect([$copieNova]));

        $this->assertFalse(User::existeAvecUsernamePanelys('0701020324'));
        $this->assertStringContainsString('déjà créé', $retour['danger']);
    }

    /**
     * Le numéro est pris par un compte COOPÉRATIVE : l'agent doit lire qu'aucun
     * délégué n'a été créé, et pourquoi. « Délégué déjà créé » lui aurait fait
     * croire que c'était fait.
     */
    public function test_l_action_nova_signale_un_numero_pris_par_un_autre_profil(): void
    {
        User::factory()->create(['type' => 'COOPERATIVE', 'username_panelys' => '2250701020325']);
        $demande = $this->demande('0701020325', 1);

        $retour = (new ValidateDelegue())->handle(new ActionFields(collect(), collect()), collect([$demande]));

        $this->assertFalse(User::existeAvecUsernamePanelys('0701020325', 'DELEGUE'));
        $this->assertStringContainsString('autre type de compte', $retour['danger']);
        $this->assertStringNotContainsString('déjà créé', $retour['danger']);
        $this->assertSame(1, (int) $demande->fresh()->status);
    }

    /**
     * L'ancienne règle de recherche (« retirer 225 en tête ») est conservée
     * pour les numéros hors format, par exemple un ancien numéro à 8 chiffres.
     */
    public function test_create_delegue_retrouve_un_ancien_numero_a_8_chiffres(): void
    {
        $this->demande('01020326', 1);

        $this->appelPush('create-delegue', ['username' => '22501020326'])->assertOk();

        $this->assertSame('22501020326', User::where('phone', '01020326')->value('username_panelys'));
    }

    // ------------------------------------------------------------------------
    // OUTILS
    // ------------------------------------------------------------------------

    /** Une demande de création de délégué, telle que l'écrit CreateDelegueSave. */
    private function demande(string $telephone, int $statut = 1): DelegueSave
    {
        $demande = new DelegueSave();
        $demande->reference = 'AX' . substr($telephone, -4);
        $demande->lastname = 'Test';
        $demande->firstname = 'Delegue';
        $demande->email = 'delegue' . $telephone . '@example.test';
        $demande->phone = $telephone;
        $demande->username = $telephone; // toujours SANS 225
        $demande->status = $statut;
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
