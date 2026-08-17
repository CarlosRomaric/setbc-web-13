<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Year\PurchaseExcel;
use App\Http\Livewire\Year\PurchaseTable;
use App\Jobs\PurchaseExportDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'EXTRACTION DES ACHATS D'UNE CAMPAGNE
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  ⚠️⚠️ CE QUE CE FICHIER GARDE AVANT TOUT : LA BONNE ANNÉE
 * ----------------------------------------------------------------------------
 *
 * Cette extraction sert à récupérer une campagne PASSÉE. Se tromper de campagne
 * ne produit AUCUNE erreur : le fichier part, il est bien formé, ses totaux
 * s'additionnent — ils décrivent simplement une autre année. Et un fichier envoyé
 * par mail ne se rattrape pas.
 *
 * ⚠️ Chaque test place volontairement une campagne EN COURS bien garnie à côté de
 * la campagne demandée. C'est ce LEURRE qui rend les tests capables d'attraper la
 * confusion : sans lui, un code qui retomberait sur « la campagne active » ne
 * trouverait rien et paraîtrait correct.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI IL N'Y A PLUS DE SERVICE DÉDIÉ
 * ----------------------------------------------------------------------------
 *
 * YearPurchaseExportService dupliquait celui des achats : mêmes seize colonnes,
 * mêmes valeurs, mêmes défauts — périmètre lu dans une session ABSENTE en worker,
 * classeur monté en mémoire, et un « if (empty($values)) return $query; » qui
 * ABANDONNAIT le filtre au lieu de l'appliquer.
 *
 * La campagne n'étant qu'un critère de plus, les deux extractions passent
 * désormais par le même service. Ce fichier vérifie que ce critère fait
 * exactement son travail.
 */
class YearPurchaseExportTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagnePassee;
    private Year $campagneEnCours;
    private Delegation $nord;
    private Agribusiness $coopNord;
    private Agribusiness $coopSud;
    private User $delegueNord;
    private User $delegueSud;
    private User $conseil;

    /** @var string[] */
    private array $fichiers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();

        $this->campagnePassee = Year::factory()->past()->forSpeculation($this->cacao)
            ->create(['name' => 'Campagne 2024-2025']);

        $this->campagneEnCours = Year::factory()->current()->forSpeculation($this->cacao)
            ->create(['name' => 'Campagne 2025-2026']);

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->coopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->coopSud = Agribusiness::factory()->forDelegation($sud)->create();

        $this->delegueNord = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $this->delegueSud = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $this->coopSud->id,
        ]);

        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session(['speculation_id' => $this->cacao->id]);
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function achat(User $auteur, string $reference, Year $campagne, string $date = '2025-02-10 09:00:00'): Purchase
    {
        return Purchase::factory()
            ->byUser($auteur)
            ->forYear($campagne)
            ->create(['reference' => $reference, 'created_at' => $date]);
    }

    /** Les critères tels que l'écran de campagne les transmet. */
    private function criteres(User $user, array $ajouts = []): array
    {
        return array_merge([
            'userId' => $user->id,
            'year_id' => $this->campagnePassee->id,
            'speculation_id' => $this->cacao->id,
        ], $ajouts);
    }

    private function referencesExportees(User $user, array $ajouts = []): array
    {
        return (new PurchaseExportService($this->criteres($user, $ajouts)))
            ->query()->pluck('reference')->all();
    }

    // ------------------------------------------------------------------------
    // ⚠️ LA CAMPAGNE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST CENTRAL : LE FICHIER PORTE SUR LA CAMPAGNE DEMANDÉE.
     *
     * Les deux assertions comptent autant l'une que l'autre. La première seule
     * laisserait passer un fichier contenant les DEUX campagnes mélangées — un
     * défaut invisible à l'œil, et qui double les totaux.
     */
    public function test_le_fichier_porte_sur_la_campagne_demandee(): void
    {
        $this->achat($this->delegueNord, 'PASSEE-1', $this->campagnePassee);
        $this->achat($this->delegueNord, 'ENCOURS-1', $this->campagneEnCours);

        $exportees = $this->referencesExportees($this->conseil);

        $this->assertContains('PASSEE-1', $exportees);
        $this->assertNotContains('ENCOURS-1', $exportees, 'Le fichier contient un achat de la campagne EN COURS.');
    }

    /**
     * ⚠️ LA CAMPAGNE IMPOSÉE L'EMPORTE SUR LA SPÉCULATION, TOUJOURS.
     *
     * On demande la campagne passée du Cacao tout en posant une AUTRE spéculation
     * en session. Si le calcul par spéculation reprenait la main — l'inversion la
     * plus facile à commettre en relisant le service — le fichier basculerait sur
     * la campagne en cours du Café, sans le moindre signal.
     */
    public function test_la_campagne_imposee_l_emporte_sur_la_speculation(): void
    {
        $cafe = Speculation::factory()->cafe()->create();
        $campagneCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $this->achat($this->delegueNord, 'PASSEE-CACAO', $this->campagnePassee);
        $this->achat($this->delegueNord, 'ENCOURS-CAFE', $campagneCafe);

        foreach ([$cafe->id, 'tout', null] as $speculation) {
            $exportees = $this->referencesExportees($this->conseil, ['speculation_id' => $speculation]);

            $this->assertContains('PASSEE-CACAO', $exportees);
            $this->assertNotContains(
                'ENCOURS-CAFE',
                $exportees,
                'La spéculation a repris la main sur la campagne imposée.'
            );
        }
    }

    /**
     * ⚠️ SANS SESSION — LES CONDITIONS RÉELLES DU WORKER.
     *
     * L'ancien service calculait son périmètre avec « session()->get(…) » alors
     * qu'il s'exécute dans une file d'attente, où il n'y a pas de session : la
     * valeur y était toujours nulle, et la liste d'identifiants vide faisait
     * ABANDONNER le filtre. Le fichier débordait donc la coopérative demandée.
     *
     * ⚠️ Ce test ne pose AUCUNE session, délibérément.
     */
    public function test_la_cooperative_demandee_borne_le_fichier_sans_session(): void
    {
        session()->flush();

        $this->achat($this->delegueNord, 'PASSEE-NORD', $this->campagnePassee);
        $this->achat($this->delegueSud, 'PASSEE-SUD', $this->campagnePassee);

        $exportees = $this->referencesExportees($this->conseil, [
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $this->assertContains('PASSEE-NORD', $exportees);
        $this->assertNotContains(
            'PASSEE-SUD',
            $exportees,
            "Le fichier déborde la coopérative demandée : le périmètre n'est pas lu depuis les critères."
        );
    }

    /** Une délégation n'exporte que sa délégation, sur la campagne demandée. */
    public function test_une_delegation_n_exporte_que_sa_delegation(): void
    {
        $this->achat($this->delegueNord, 'PASSEE-NORD', $this->campagnePassee);
        $this->achat($this->delegueSud, 'PASSEE-SUD', $this->campagnePassee);

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $exportees = $this->referencesExportees($agent);

        $this->assertContains('PASSEE-NORD', $exportees);
        $this->assertNotContains('PASSEE-SUD', $exportees);
    }

    /** Seuls les achats saisis par un délégué sont extraits. */
    public function test_le_fichier_ne_contient_que_les_achats_des_delegues(): void
    {
        $this->achat($this->delegueNord, 'PASSEE-DELEGUE', $this->campagnePassee);

        $magasinier = User::factory()->create([
            'type' => 'MAGASINIER',
            'agribusiness_id' => $this->coopNord->id,
        ]);
        $this->achat($magasinier, 'PASSEE-MAGASINIER', $this->campagnePassee);

        $exportees = $this->referencesExportees($this->conseil);

        $this->assertContains('PASSEE-DELEGUE', $exportees);
        $this->assertNotContains('PASSEE-MAGASINIER', $exportees);
    }

    // ------------------------------------------------------------------------
    // LE FICHIER LUI-MÊME
    // ------------------------------------------------------------------------

    /**
     * Le fichier produit est un vrai classeur, avec les seize en-têtes attendus.
     *
     * ⚠️ Les deux fautes d'orthographe d'origine — « Reférence » et « Date
     * d'echeance » — sont CONSERVÉES : des destinataires ont des tableurs et des
     * macros calés sur ces intitulés exacts.
     */
    public function test_le_fichier_produit_porte_les_entetes_attendus(): void
    {
        $farmer = Farmer::factory()->create(['lastname' => 'TRAORE', 'firstname' => 'Awa']);

        $achat = Purchase::factory()
            ->byUser($this->delegueNord)
            ->forYear($this->campagnePassee)
            ->forFarmer($farmer)
            ->create(['reference' => 'PASSEE-1', 'created_at' => '2025-02-10 09:00:00']);

        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => 'SAC-1',
            'weight' => 80,
            'amount' => 50000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chemin = tempnam(sys_get_temp_dir(), 'annee') . '.xlsx';
        $this->fichiers[] = $chemin;

        $service = new PurchaseExportService($this->criteres($this->conseil, [
            'start_date' => '2025-02-01',
            'end_date' => '2025-02-28',
        ]));

        $ecrites = $service->ecrireClasseur($chemin);

        $lignes = IOFactory::load($chemin)->getActiveSheet()->toArray();

        $this->assertSame(1, $ecrites);
        $this->assertSame(PurchaseExportService::ENTETES, $lignes[0]);
        $this->assertSame('PASSEE-1', $lignes[1][0]);
        $this->assertSame('10/02/2025', $lignes[1][1]);
        $this->assertSame('80', (string) $lignes[1][3]);
    }

    // ------------------------------------------------------------------------
    // LA FENÊTRE D'EXTRACTION
    // ------------------------------------------------------------------------

    /** La fenêtre, montée avec les critères que l'écran lui transmet. */
    private function fenetre(string $debut, string $fin)
    {
        return Livewire::actingAs($this->conseil)
            ->test(PurchaseExcel::class, ['queryPurchase' => $this->criteres($this->conseil)])
            ->set('email', 'destinataire@example.test')
            ->set('startDate', $debut)
            ->set('endDate', $fin);
    }

    /**
     * ⚠️ LA CAMPAGNE SURVIT AU PASSAGE PAR LA FENÊTRE ET LA FILE D'ATTENTE.
     *
     * C'est le maillon le plus facile à casser sans s'en rendre compte : la clé
     * « year_id » traverse l'écran, la fenêtre, la charge du job, puis le service.
     * Il suffit qu'un maillon la filtre ou la renomme pour que le fichier décrive
     * l'année en cours — sans erreur nulle part.
     */
    public function test_la_campagne_est_transmise_jusqu_au_job(): void
    {
        Queue::fake();

        $this->achat($this->delegueNord, 'PASSEE-1', $this->campagnePassee);

        $this->fenetre('2025-02-01', '2025-02-28')->call('exportSelected');

        Queue::assertPushed(PurchaseExportDataJob::class, function ($job) {
            return (string) ($job->queryPurchase['year_id'] ?? null) === (string) $this->campagnePassee->id;
        });
    }

    /**
     * ⚠️ LA PÉRIODE N'EST PLUS FIGÉE À SEPT JOURS.
     *
     * Le champ de fin était en lecture seule et recalculé à chaque changement de
     * début. Sur cet écran-ci, c'était particulièrement pénible : on y vient
     * justement récupérer une campagne ENTIÈRE, révolue.
     */
    public function test_choisir_une_date_de_debut_n_impose_plus_de_date_de_fin(): void
    {
        $composant = Livewire::actingAs($this->conseil)
            ->test(PurchaseExcel::class, ['queryPurchase' => $this->criteres($this->conseil)])
            ->set('startDate', '2025-02-01');

        $this->assertNull(
            $composant->get('endDate'),
            'La date de fin est de nouveau imposée à sept jours après le début.'
        );
    }

    /** L'extraction part sur la file dédiée. */
    public function test_l_extraction_part_sur_la_file_dediee(): void
    {
        Queue::fake();

        $this->achat($this->delegueNord, 'PASSEE-1', $this->campagnePassee);

        $this->fenetre('2025-02-01', '2025-02-28')->call('exportSelected');

        Queue::assertPushedOn('exports', PurchaseExportDataJob::class);
    }

    /** Au-delà du plafond, l'extraction est refusée avec le chiffre. */
    public function test_au_dela_du_plafond_l_extraction_est_refusee(): void
    {
        Queue::fake();

        config(['setbc.exports.purchase_max_rows' => 1]);

        $this->achat($this->delegueNord, 'PASSEE-1', $this->campagnePassee);
        $this->achat($this->delegueNord, 'PASSEE-2', $this->campagnePassee);

        $composant = $this->fenetre('2025-02-01', '2025-02-28')->call('exportSelected');

        Queue::assertNothingPushed();
        $this->assertStringContainsString('2', $composant->get('dateError'));
    }

    /**
     * ⚠️ LE COMPTAGE ANNONCÉ NE DOIT COMPTER QUE LA CAMPAGNE DEMANDÉE.
     *
     * Un comptage qui déborderait sur la campagne en cours refuserait des
     * extractions parfaitement légitimes, en annonçant un volume qui n'existe pas.
     */
    public function test_le_comptage_ignore_la_campagne_en_cours(): void
    {
        $this->achat($this->delegueNord, 'PASSEE-1', $this->campagnePassee);

        for ($i = 0; $i < 5; $i++) {
            $this->achat($this->delegueNord, 'ENCOURS-' . $i, $this->campagneEnCours);
        }

        $service = new PurchaseExportService($this->criteres($this->conseil, [
            'start_date' => '2025-02-01',
            'end_date' => '2025-02-28',
        ]));

        $this->assertSame(1, $service->nombreDeLignes());
    }

    // ------------------------------------------------------------------------
    // LE LIEN ÉCRAN -> FENÊTRE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'ÉCRAN TRANSMET BIEN SA CAMPAGNE À LA FENÊTRE.
     *
     * Premier maillon de la chaîne. Sans lui, tout le reste est correct et le
     * fichier reste faux.
     */
    public function test_l_ecran_transmet_sa_campagne_a_la_fenetre(): void
    {
        $this->actingAs($this->conseil);

        $composant = Livewire::test(PurchaseTable::class, ['year' => $this->campagnePassee]);
        $composant->call('exportSelected');

        $emissions = collect($composant->payload['effects']['emits'] ?? []);

        $ouverture = $emissions->firstWhere('event', 'openModal');

        $this->assertNotNull($ouverture, "L'écran n'a pas ouvert la fenêtre d'extraction.");

        $criteres = $ouverture['params'][1]['queryPurchase'] ?? [];

        $this->assertSame(
            (string) $this->campagnePassee->id,
            (string) ($criteres['year_id'] ?? null),
            "L'écran n'a pas transmis la campagne consultée à la fenêtre d'extraction."
        );
    }
}
