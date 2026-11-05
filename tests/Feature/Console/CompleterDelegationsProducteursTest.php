<?php

namespace Tests\Feature\Console;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Console\Commands\CompleterDelegationsProducteurs;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  farmers:completer-delegations — UNE DR POUR CHAQUE PRODUCTEUR QUI N'EN A PAS
 * ============================================================================
 *
 * farmers.delegation est une chaîne libre : plusieurs chemins de création y ont
 * laissé NULL ou ''. La commande la déduit, dans l'ordre, du département, du
 * préfixe du matricule CCC, puis de la coopérative ; elle ne tranche jamais
 * entre un département et un matricule qui se contredisent.
 */
class CompleterDelegationsProducteursTest extends TestCase
{
    use DatabaseTransactions;

    /** Lance la commande et rend sa sortie. */
    private function lancer(array $options = []): string
    {
        Artisan::call('farmers:completer-delegations', $options);

        return Artisan::output();
    }

    private Delegation $abidjan;
    private Delegation $divo;
    private Delegation $man;

    /**  string[] CSV de sauvegarde présents avant le test, pour ne supprimer que les nôtres. */
    private array $sauvegardesAvant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sauvegardesAvant = $this->sauvegardes();

        $this->abidjan = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $this->divo = Delegation::factory()->create(['identifier' => '07', 'delegation_name' => 'DIVO']);
        $this->man = Delegation::factory()->create(['identifier' => '10', 'delegation_name' => 'MAN']);

        Departement::create(['name' => 'Grand-Lahou', 'delegation_id' => '02', 'code_ccc' => '38']);
        Departement::create(['name' => 'Lakota', 'delegation_id' => '07', 'code_ccc' => '45']);
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->sauvegardes(), $this->sauvegardesAvant) as $csv) {
            unlink($csv);
        }
        parent::tearDown();
    }

    private function sauvegardes(): array
    {
        return glob(storage_path('app/relocalisations/delegations_*.csv')) ?: [];
    }

    /** Sans --appliquer, la commande n'écrit rien. */
    public function test_la_simulation_ne_modifie_rien(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => null, 'departement' => 'Grand-Lahou']);

        $this->assertStringContainsString('1 a modifier', $this->lancer());

        $this->assertNull($farmer->fresh()->delegation);
    }

    /** Les trois règles, dans l'ordre : département, matricule, coopérative. */
    public function test_la_dr_se_deduit_du_departement_puis_du_matricule_puis_de_la_cooperative(): void
    {
        $coop = Agribusiness::factory()->forDelegation($this->divo)->create();

        // Règle 1 : le département l'emporte même quand le matricule dit autre chose ? Non — voir le test
        // des contradictions. Ici le département et le matricule sont d'accord.
        $parDepartement = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => null, 'departement' => 'Grand-Lahou']);
        // Règle 2 : DR vide (pas NULL) et pas de département, le matricule CCC 02… donne ABIDJAN.
        $parMatricule = Farmer::factory()->create(['identifier' => '02380301687', 'delegation' => '', 'departement' => null]);
        // Règle 2 bis : le préfixe 15 vaut 10 (MAN), comme dans les imports.
        $quinze = Farmer::factory()->create(['identifier' => '15010203040', 'delegation' => null, 'departement' => null]);
        // Règle 3 : pré-enregistré (matricule non CCC), seule la coopérative renseigne.
        $parCoop = Farmer::factory()->forAgribusiness($coop)->create(['identifier' => '10U29Z99133', 'delegation' => null, 'departement' => null]);
        // Déjà rattaché : hors du périmètre, ne doit pas bouger.
        $dejaBon = Farmer::factory()->create(['identifier' => '07010203040', 'delegation' => 'DIVO', 'departement' => null]);

        $this->assertStringContainsString('4 a modifier (departement 1, matricule 2, cooperative 1)', $this->lancer(['--appliquer' => true]));

        $this->assertSame('ABIDJAN', $parDepartement->fresh()->delegation);
        $this->assertSame('ABIDJAN', $parMatricule->fresh()->delegation);
        $this->assertSame('MAN', $quinze->fresh()->delegation);
        $this->assertSame('DIVO', $parCoop->fresh()->delegation);
        $this->assertSame('DIVO', $dejaBon->fresh()->delegation);
    }

    /** Département et matricule en désaccord : on signale, on n'écrit pas. */
    public function test_une_contradiction_entre_departement_et_matricule_est_laissee_telle_quelle(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => '07010203040', 'delegation' => null, 'departement' => 'Grand-Lahou']);

        $this->assertStringContainsString('1 contradictions', $this->lancer(['--appliquer' => true]));

        $this->assertNull($farmer->fresh()->delegation);
    }

    /** Ni département, ni matricule CCC, ni coopérative : irrésoluble, signalé. */
    public function test_un_producteur_sans_aucun_indice_est_signale_irresoluble(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => 'FRMAB12345', 'delegation' => null, 'departement' => null]);

        $this->assertStringContainsString('1 irresolubles', $this->lancer(['--appliquer' => true]));

        $this->assertNull($farmer->fresh()->delegation);
    }

    /** Une DR hors référentiel n'est reprise qu'avec --hors-referentiel. */
    public function test_les_dr_hors_referentiel_ne_sont_reprises_que_sur_demande(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => 'FRMAB12346', 'delegation' => 'ZOUKOUGBEU', 'departement' => 'Lakota']);

        $this->lancer(['--appliquer' => true]);
        $this->assertSame('ZOUKOUGBEU', $farmer->fresh()->delegation);

        $this->lancer(['--appliquer' => true, '--hors-referentiel' => true]);
        $this->assertSame('DIVO', $farmer->fresh()->delegation);
    }

    /**
     * « Abidjan » est la bonne DR, seule son écriture diffère du référentiel.
     *
     * --matricule fait entrer ce producteur dans les candidats. Sans
     * --hors-referentiel, on ne touche à rien. Avant le correctif, la commande
     * plantait ici (« Undefined array key "" »), même en simulation.
     */
    public function test_une_dr_valide_mal_ecrite_ciblee_par_matricule_ne_fait_pas_planter_la_commande(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => 'Abidjan', 'departement' => null]);

        $sortie = $this->lancer(['--appliquer' => true, '--matricule' => ['02380103176']]);

        $this->assertStringContainsString('0 a modifier', $sortie);
        $this->assertSame('Abidjan', $farmer->fresh()->delegation);
    }

    /**
     * Avec --hors-referentiel, l'orthographe est corrigée SANS changer de région.
     *
     * Les deux producteurs couvrent les deux chemins qui plantaient ou se
     * trompaient : le premier n'a aucun indice, le second a un département qui
     * désigne une AUTRE DR (Lakota = DIVO), et il doit quand même rester à ABIDJAN.
     */
    public function test_hors_referentiel_corrige_l_orthographe_sans_changer_de_region(): void
    {
        $sansIndice = Farmer::factory()->create(['identifier' => 'FRMAB12347', 'delegation' => 'ABIDJAN.', 'departement' => null, 'agribusiness_id' => null]);
        $autreIndice = Farmer::factory()->create(['identifier' => 'FRMAB12348', 'delegation' => 'A-BIDJAN', 'departement' => 'Lakota']);
        $lot = '44444444-2222-3333-4444-555555555555';

        $sortie = $this->lancer(['--appliquer' => true, '--hors-referentiel' => true, '--lot' => $lot]);

        $this->assertStringContainsString('dont 2 corrections d orthographe', $sortie);
        $this->assertSame('ABIDJAN', $sansIndice->fresh()->delegation);
        $this->assertSame('ABIDJAN', $autreIndice->fresh()->delegation);
        $this->assertSame(
            ['orthographe', 'orthographe'],
            DB::table('farmer_delegation_regularisations')->where('lot', $lot)->pluck('regle')->all()
        );
    }

    /**
     * LE CAS LE PLUS GRAVE : --matricule et --hors-referentiel combinés.
     * DIVO est une DR valide : le matricule 02 (ABIDJAN) ne doit pas la remplacer.
     */
    public function test_une_dr_valide_n_est_pas_ecrasee_par_matricule_et_hors_referentiel(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => 'DIVO', 'departement' => null]);

        $sortie = $this->lancer(['--appliquer' => true, '--hors-referentiel' => true, '--matricule' => ['02380103176']]);

        $this->assertStringContainsString('0 a modifier', $sortie);
        $this->assertSame('DIVO', $farmer->fresh()->delegation);
    }

    /** --matricule restreint le périmètre et laisse une trace des valeurs d'avant. */
    public function test_le_perimetre_se_restreint_a_des_matricules_et_laisse_une_sauvegarde(): void
    {
        $vise = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => null, 'departement' => 'Grand-Lahou']);
        $autre = Farmer::factory()->create(['identifier' => '02380301687', 'delegation' => null, 'departement' => 'Grand-Lahou']);

        $this->lancer(['--appliquer' => true, '--matricule' => ['02380103176']]);

        $this->assertSame('ABIDJAN', $vise->fresh()->delegation);
        $this->assertNull($autre->fresh()->delegation);

        $nouveaux = array_diff($this->sauvegardes(), $this->sauvegardesAvant);
        $this->assertCount(1, $nouveaux);
        $csv = array_map('str_getcsv', file(reset($nouveaux)));
        $this->assertSame(['id', 'identifier', 'delegation_avant', 'delegation_apres', 'regle'], $csv[0]);
        $this->assertSame(['02380103176', '', 'ABIDJAN', 'departement'], array_slice($csv[1], 1));
    }

    /**
     * --kyc ne retient que les statuts demandés. La demande d'origine visait les
     * KYC '0' et '1' (carte délivrée) : un pré-enregistré ('-2') reste tel quel.
     */
    public function test_le_perimetre_se_restreint_aux_statuts_kyc_demandes(): void
    {
        $carte = Farmer::factory()->create(['identifier' => '02380103176', 'kyc' => '1', 'delegation' => null, 'departement' => null]);
        $sansCarte = Farmer::factory()->create(['identifier' => '02380301687', 'kyc' => '0', 'delegation' => null, 'departement' => null]);
        $preEnregistre = Farmer::factory()->create(['identifier' => '02380301688', 'kyc' => '-2', 'delegation' => null, 'departement' => null]);

        $this->lancer(['--appliquer' => true, '--kyc' => ['0', '1']]);

        $this->assertSame('ABIDJAN', $carte->fresh()->delegation);
        $this->assertSame('ABIDJAN', $sansCarte->fresh()->delegation);
        $this->assertNull($preEnregistre->fresh()->delegation);
    }

    /**
     * Chaque producteur modifié laisse UNE ligne de journal, rattachée au lot et
     * au compte transmis — c'est ce journal que la page /developer affiche et
     * exporte. La simulation, elle, n'en écrit aucune.
     */
    public function test_l_application_inscrit_chaque_producteur_au_journal_et_la_simulation_rien(): void
    {
        $farmer = Farmer::factory()->create([
            'identifier' => '10380103176', 'kyc' => '1', 'delegation' => '', 'departement' => null,
            'lastname' => 'KOUASSI', 'firstname' => 'Yao',
        ]);
        $lot = '11111111-2222-3333-4444-555555555555';

        $this->lancer(['--lot' => $lot, '--matricule' => ['10380103176']]);
        $this->assertSame(0, DB::table('farmer_delegation_regularisations')->where('lot', $lot)->count());

        $this->lancer(['--appliquer' => true, '--lot' => $lot, '--utilisateur' => 'compte-du-test', '--matricule' => ['10380103176']]);

        $ligne = DB::table('farmer_delegation_regularisations')->where('lot', $lot)->first();
        $this->assertNotNull($ligne);
        $this->assertSame(trim((string) $farmer->id), $ligne->farmer_id);
        $this->assertSame('10380103176', $ligne->identifier);
        $this->assertSame('KOUASSI Yao', $ligne->farmer_name);
        $this->assertSame('1', $ligne->kyc);
        $this->assertSame('', $ligne->delegation_avant);
        $this->assertSame('MAN', $ligne->delegation_apres);
        $this->assertSame('matricule', $ligne->regle);
        $this->assertSame('compte-du-test', $ligne->user_id);
    }

    /**
     * Les écritures sont groupées par paquets de 150 (SQL Server refuse plus de
     * 2 100 paramètres par requête). Plus de producteurs qu'un paquet, vers deux
     * DR : tous doivent être modifiés ET journalisés, sans perte aux frontières.
     */
    public function test_les_ecritures_par_paquets_n_oublient_aucun_producteur(): void
    {
        $lot = '22222222-2222-3333-4444-555555555555';
        $matricules = [];
        for ($i = 0; $i < 320; $i++) {
            // 02… -> ABIDJAN, 07… -> DIVO ; « 99 » au milieu pour ne pas croiser un vrai matricule.
            $matricules[] = $matricule = ($i % 2 ? '02' : '07') . '99' . str_pad((string) $i, 7, '0', STR_PAD_LEFT);
            Farmer::factory()->create(['identifier' => $matricule, 'delegation' => null, 'departement' => null]);
        }

        $this->lancer(['--appliquer' => true, '--lot' => $lot, '--matricule' => $matricules]);

        $journal = DB::table('farmer_delegation_regularisations')->where('lot', $lot);
        $this->assertSame(320, (clone $journal)->count());
        $this->assertSame(160, (clone $journal)->where('delegation_apres', 'DIVO')->count());
        $this->assertSame(0, Farmer::whereIn('identifier', $matricules)->whereNull('delegation')->count());
    }

    /**
     * Deux écritures ne tournent jamais en même temps : la seconde s'arrête sans
     * rien modifier (sinon : même lot écrit deux fois, journal en double).
     * La simulation, elle, reste possible pendant qu'une écriture tourne.
     */
    public function test_une_ecriture_deja_en_cours_bloque_la_seconde_mais_pas_la_simulation(): void
    {
        $farmer = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => null, 'departement' => null]);

        // On prend le verrou à la place d'une « première écriture » en cours.
        $verrou = Cache::lock(CompleterDelegationsProducteurs::VERROU, 60);
        $this->assertTrue($verrou->get());

        try {
            $code = Artisan::call('farmers:completer-delegations', ['--appliquer' => true, '--matricule' => ['02380103176']]);
            $this->assertSame(1, $code);
            $this->assertStringContainsString('deja en cours', Artisan::output());
            $this->assertNull($farmer->fresh()->delegation);

            $this->assertStringContainsString('1 a modifier', $this->lancer(['--matricule' => ['02380103176']]));
        } finally {
            $verrou->release();
        }

        // Verrou rendu : l'écriture passe, et rend elle-même le verrou en fin de course.
        $this->assertSame(0, Artisan::call('farmers:completer-delegations', ['--appliquer' => true, '--matricule' => ['02380103176']]));
        $this->assertSame('ABIDJAN', $farmer->fresh()->delegation);
        $this->assertTrue(Cache::lock(CompleterDelegationsProducteurs::VERROU, 1)->get());
    }

    /**
     * LE GARDE-FOU DE L'UPDATE : si la DR d'un producteur change ENTRE la
     * lecture des candidats et l'écriture (synchro mobile, autre écran), la
     * commande ne l'écrase pas et ne l'inscrit pas au journal.
     *
     * On reproduit cette course : juste après la requête qui lit les candidats,
     * un « autre processus » pose DIVO sur l'un d'eux.
     */
    public function test_une_dr_posee_pendant_l_execution_n_est_pas_ecrasee(): void
    {
        $intact = Farmer::factory()->create(['identifier' => '02380103176', 'delegation' => null, 'departement' => null]);
        $concurrent = Farmer::factory()->create(['identifier' => '02380301687', 'delegation' => null, 'departement' => null]);
        $lot = '33333333-2222-3333-4444-555555555555';

        $dejaFait = false;
        DB::listen(function ($requete) use (&$dejaFait, $concurrent) {
            // La lecture des candidats est la première requête sur farmers qui
            // ramène lastname : ses résultats sont déjà en mémoire quand on
            // modifie la base, exactement comme dans une vraie course.
            if (!$dejaFait && str_contains($requete->sql, 'lastname') && str_contains($requete->sql, 'farmers')) {
                $dejaFait = true;
                DB::table('farmers')->where('id', $concurrent->id)->update(['delegation' => 'DIVO']);
            }
        });

        $sortie = $this->lancer(['--appliquer' => true, '--lot' => $lot, '--matricule' => ['02380103176', '02380301687']]);

        $this->assertTrue($dejaFait, 'la course n a pas ete reproduite');
        $this->assertStringContainsString('1 producteurs mis a jour', $sortie);
        $this->assertStringContainsString('1 ignores', $sortie);
        $this->assertSame('ABIDJAN', $intact->fresh()->delegation);
        $this->assertSame('DIVO', $concurrent->fresh()->delegation);
        $this->assertSame(['02380103176'], DB::table('farmer_delegation_regularisations')->where('lot', $lot)->pluck('identifier')->all());
    }
}
