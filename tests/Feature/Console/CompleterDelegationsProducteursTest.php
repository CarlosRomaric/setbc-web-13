<?php

namespace Tests\Feature\Console;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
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
}
