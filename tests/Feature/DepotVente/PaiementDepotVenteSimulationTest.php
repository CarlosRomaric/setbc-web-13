<?php

namespace Tests\Feature\DepotVente;

use App\Http\Livewire\DepotVente\PaiementDepotVente;
use App\Models\Agribusiness;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\FakePush;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  SIMULATION DU PAIEMENT D'UN DÉPÔT-VENTE — PLAFOND CARTE 4 000 000 FCFA
 * ============================================================================
 *
 * Le parcours est rejoué de bout en bout dans le composant Livewire, comme le
 * fait l'agent au back-office : choix du mode de paiement, saisie du montant
 * carte, validation (save), puis confirmation (denied) qui déclenche le virement.
 *
 * Aucun franc ne bouge :
 *  - Panelys Push est remplacé par FakePush, qui note chaque virement demandé ;
 *  - le solde de la coopérative (appel HTTP à Push) est simulé par un
 *    utilisateur dont getToken()/getSolde() renvoient un solde choisi par le test.
 */
class PaiementDepotVenteSimulationTest extends TestCase
{
    use DatabaseTransactions;
    use NeutralizesShutdownObservers;

    private FakePush $push;
    private Agribusiness $cooperative;
    private Year $campagne;

    protected function setUp(): void
    {
        parent::setUp();

        // Le paiement enregistre l'achat : sans cela, PurchaseObserver programme
        // un recalcul de hash à l'extinction de PHP (fatal masqué, exit 255).
        $this->neutralizeShutdownObservers();

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->campagne = Year::factory()->create(['speculation_id' => $speculation->id, 'state' => 1]);
        $this->cooperative = Agribusiness::factory()->create(['pos_id' => 4242]);

        $this->connecterAgentAvecSolde(10_000_000);
    }

    // ------------------------------------------------------------------
    //  Outillage
    // ------------------------------------------------------------------

    /** Connecte un agent de la coopérative dont le solde Push est simulé. */
    private function connecterAgentAvecSolde(int $solde): void
    {
        $agent = User::factory()->coop($this->cooperative)->create();

        $agentSimule = new class extends User {
            public static int $soldeSimule = 0;

            public function getToken(): object|bool|array|string
            {
                return 'jeton-de-test';
            }

            public function getSolde(): ?object
            {
                return (object) ['object' => [
                    (object) ['isManager' => true, 'balance' => static::$soldeSimule],
                ]];
            }
        };
        $agentSimule::$soldeSimule = $solde;

        $agentSimule = $agentSimule->newFromBuilder($agent->getAttributes());
        $agentSimule->setRelation('agribusiness', $this->cooperative);

        $this->actingAs($agentSimule);
    }

    /** Dépôt-vente en attente, d'un montant total donné, pour un producteur de kyc donné. */
    private function depotVente(int $montantTotal, ?string $kyc): Depotvente
    {
        $producteur = Farmer::factory()->forAgribusiness($this->cooperative)->create(['kyc' => $kyc]);

        $achat = Purchase::factory()
            ->forFarmer($producteur)
            ->forYear($this->campagne)
            ->create(['status' => 'EN ATTENTE', 'cash_amount' => 0]);

        // SQL direct : l'observer de PurchaseItem casse DatabaseTransactions.
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => 'SAC' . strtoupper(Str::random(6)),
            'weight' => 1000,
            'amount' => $montantTotal,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Depotvente::forceCreate([
            'agribusiness_id' => $this->cooperative->id,
            'farmer_id' => $producteur->id,
            'purchase_id' => $achat->id,
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 0,
        ]);
    }

    /** L'agent ouvre la modale, choisit le mode, saisit le montant carte et valide. */
    private function payer(Depotvente $depot, string $mode, int $montantCarte)
    {
        return Livewire::test(PaiementDepotVente::class, ['depotvente' => $depot])
            ->call($mode)
            ->set('cardAmount', $montantCarte)
            ->call('save');
    }

    private function assertPaye(Depotvente $depot, int $carte, int $especes): void
    {
        $this->assertSame(1, (int) $depot->fresh()->status, 'Le dépôt-vente doit être soldé.');

        $achat = $depot->purchase->fresh();
        $this->assertSame('PAYE', $achat->status);
        $this->assertSame($carte, (int) $achat->amount_push);
        $this->assertSame($especes, (int) $achat->cash_amount);
    }

    private function assertNonPaye(Depotvente $depot): void
    {
        $this->assertSame(0, (int) $depot->fresh()->status);
        $this->assertNotSame('PAYE', $depot->purchase->fresh()->status);
    }

    // ------------------------------------------------------------------
    //  P1 — Le nouveau plafond kyc 1
    // ------------------------------------------------------------------

    public function test_kyc1_3_500_000_tout_sur_carte_est_paye(): void
    {
        $depot = $this->depotVente(3_500_000, '1');

        $this->payer($depot, 'paiementTotal', 3_500_000)
            ->assertHasNoErrors()
            ->assertSet('amountMaxCard', 4_000_000)
            ->call('denied');

        $this->assertCount(1, $this->push->transfers);
        $this->assertSame(3_500_000, $this->push->transfers[0]['amount']);
        $this->assertSame(4242, (int) $this->push->transfers[0]['posId']);
        $this->assertSame($depot->farmer->identifier, $this->push->transfers[0]['matricule']);
        $this->assertPaye($depot, 3_500_000, 0);
    }

    public function test_kyc1_borne_exacte_4_000_000_est_acceptee(): void
    {
        $depot = $this->depotVente(4_000_000, '1');

        $this->payer($depot, 'paiementTotal', 4_000_000)->assertHasNoErrors()->call('denied');

        $this->assertCount(1, $this->push->transfers);
        $this->assertPaye($depot, 4_000_000, 0);
    }

    public function test_kyc1_4_000_001_sur_carte_est_refuse_sans_virement(): void
    {
        $depot = $this->depotVente(4_500_000, '1');

        $this->payer($depot, 'paiementTotal', 4_000_001)->assertHasErrors('cardAmount');

        $this->assertCount(0, $this->push->transfers);
        $this->assertNonPaye($depot);
    }

    public function test_kyc1_paiement_mixte_4_000_000_carte_et_reste_en_especes(): void
    {
        $depot = $this->depotVente(4_500_000, '1');

        $this->payer($depot, 'paiementMixte', 4_000_000)->assertHasNoErrors()->call('denied');

        $this->assertSame(4_000_000, $this->push->transfers[0]['amount']);
        $this->assertPaye($depot, 4_000_000, 500_000);
    }

    public function test_le_message_kyc1_annonce_4_000_000(): void
    {
        $depot = $this->depotVente(3_000_000, '1');

        Livewire::test(PaiementDepotVente::class, ['depotvente' => $depot])
            ->call('paiementTotal')
            ->assertDispatchedBrowserEvent('alert', function ($nom, $donnees) {
                return str_contains($donnees['message'] ?? '', '4 000 000 FCFA');
            });
    }

    // ------------------------------------------------------------------
    //  P1 — Non-régression
    // ------------------------------------------------------------------

    public function test_kyc0_reste_plafonne_a_200_000(): void
    {
        $depot = $this->depotVente(300_000, '0');

        $this->payer($depot, 'paiementTotal', 300_000)
            ->assertSet('amountMaxCard', 200_000)
            ->assertHasErrors('cardAmount');

        $this->assertCount(0, $this->push->transfers);
    }

    public function test_kyc_null_reste_plafonne_a_200_000(): void
    {
        $depot = $this->depotVente(300_000, null);

        $this->payer($depot, 'paiementTotal', 300_000)
            ->assertSet('amountMaxCard', 200_000)
            ->assertHasErrors('cardAmount');

        $this->assertCount(0, $this->push->transfers);
    }

    public function test_refus_de_push_laisse_le_depot_impaye(): void
    {
        $this->push->shouldFail = true;
        $depot = $this->depotVente(3_500_000, '1');

        $this->payer($depot, 'paiementTotal', 3_500_000)->call('denied');

        $this->assertCount(1, $this->push->transfers);
        $this->assertNonPaye($depot);
    }

    public function test_solde_cooperative_insuffisant_bloque_le_virement(): void
    {
        $this->connecterAgentAvecSolde(3_000_000);
        $depot = $this->depotVente(3_500_000, '1');

        $this->payer($depot, 'paiementTotal', 3_500_000)->call('denied');

        $this->assertCount(0, $this->push->transfers);
        $this->assertNonPaye($depot);
    }

    // ------------------------------------------------------------------
    //  P1 — Chemins qui cassent sur le terrain
    // ------------------------------------------------------------------

    /**
     * La date de paiement doit être une vraie date, portable MySQL / SQL Server.
     * Le mode strict de MySQL est rétabli pour ce test.
     */
    public function test_date_paiement_est_enregistree_en_mode_strict(): void
    {
        DB::statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        $depot = $this->depotVente(3_500_000, '1');

        $this->payer($depot, 'paiementTotal', 3_500_000)->call('denied');

        $achat = $depot->purchase->fresh();
        $this->assertSame('PAYE', $achat->status);
        $this->assertSame(
            now()->startOfHour()->format('Y-m-d H:i:s'),
            \Carbon\Carbon::parse($achat->date_paiement)->format('Y-m-d H:i:s')
        );
    }

    /** Double clic sur « Confirmer » : un seul virement doit partir. */
    public function test_double_confirmation_ne_vire_qu_une_fois(): void
    {
        $depot = $this->depotVente(3_500_000, '1');

        $this->payer($depot, 'paiementTotal', 3_500_000)
            ->call('denied')
            ->call('denied');

        $this->assertCount(1, $this->push->transfers, 'Deux virements pour un seul dépôt-vente.');
    }

    /**
     * Montant confirmé modifié côté navigateur après validation : confirmedCardAmount
     * est une propriété publique Livewire, donc modifiable par le client.
     */
    public function test_montant_confirme_falsifie_au_dela_du_plafond_ne_vire_pas(): void
    {
        $depot = $this->depotVente(6_000_000, '1');

        $this->payer($depot, 'paiementMixte', 3_000_000)
            ->assertHasNoErrors()
            ->set('confirmedCardAmount', 6_000_000)
            ->call('denied');

        $this->assertSame([], array_filter(
            $this->push->transfers,
            fn ($t) => $t['amount'] > 4_000_000
        ), 'Un virement au-delà du plafond carte est parti.');
        $this->assertNonPaye($depot);
    }

    /** Plafond relevé depuis le navigateur avant la validation : refusé quand même. */
    public function test_plafond_falsifie_avant_validation_est_ignore(): void
    {
        $depot = $this->depotVente(6_000_000, '1');

        Livewire::test(PaiementDepotVente::class, ['depotvente' => $depot])
            ->call('paiementTotal')
            ->set('amountMaxCard', 99_000_000)
            ->set('cardAmount', 6_000_000)
            ->call('save')
            ->assertHasErrors('cardAmount');

        $this->assertCount(0, $this->push->transfers);
    }

    /** Total de la vente falsifié : l'espèce est recalculée depuis les sacs en base. */
    public function test_total_falsifie_ne_change_pas_les_montants_enregistres(): void
    {
        $depot = $this->depotVente(3_000_000, '1');

        $this->payer($depot, 'paiementMixte', 2_000_000)
            ->set('amountTotal', 9_000_000)
            ->call('denied');

        $this->assertPaye($depot, 2_000_000, 1_000_000);
    }

    /** Une coopérative ne peut pas ouvrir le paiement d'un dépôt-vente d'une autre. */
    public function test_depot_d_une_autre_cooperative_est_interdit(): void
    {
        $depot = $this->depotVente(1_000_000, '1');
        $depot->forceFill(['agribusiness_id' => Agribusiness::factory()->create()->id])->save();

        Livewire::test(PaiementDepotVente::class, ['depotvente' => $depot])->assertForbidden();

        $this->assertCount(0, $this->push->transfers);
    }

    /** Achat déjà PAYE par un autre chemin, dépôt-vente resté ouvert : pas de second paiement. */
    public function test_achat_deja_paye_ne_repart_pas(): void
    {
        $depot = $this->depotVente(1_000_000, '1');
        $depot->purchase->forceFill(['status' => 'PAYE'])->save();

        $this->payer($depot, 'paiementTotal', 1_000_000)->call('denied');

        $this->assertCount(0, $this->push->transfers);
        $this->assertSame(0, (int) $depot->fresh()->status);
    }

    /** Passer en « tout espèces » depuis le navigateur ne contourne pas le minimum carte. */
    public function test_tout_especes_force_pour_un_kyc1_est_refuse(): void
    {
        $depot = $this->depotVente(1_000_000, '1');

        Livewire::test(PaiementDepotVente::class, ['depotvente' => $depot])
            ->call('paiementMixte')
            ->set('step', 4)
            ->set('cardAmount', 0)
            ->call('save')
            ->assertHasErrors('cardAmount');

        $this->assertCount(0, $this->push->transfers);
    }

    /** Étape forcée à 4 après validation : le montant carte validé est quand même versé. */
    public function test_etape_forcee_apres_validation_ne_change_pas_la_repartition(): void
    {
        $depot = $this->depotVente(1_000_000, '1');

        $this->payer($depot, 'paiementMixte', 600_000)
            ->set('step', 4)
            ->call('denied');

        $this->assertPaye($depot, 600_000, 400_000);
    }

    /** Non-régression : un producteur kyc -1 est toujours réglé tout en espèces. */
    public function test_kyc_moins_1_est_regle_tout_en_especes(): void
    {
        $depot = $this->depotVente(500_000, '-1');

        $this->payer($depot, 'paiementTotal', 500_000)
            ->assertSet('step', 4)
            ->assertHasNoErrors()
            ->call('denied');

        $this->assertPaye($depot, 0, 500_000);
    }

    /** Push ne répond pas : le dépôt est bloqué, une relance ne déclenche aucun virement. */
    public function test_resultat_push_inconnu_bloque_toute_relance(): void
    {
        $this->push->noResponse = true;
        $depot = $this->depotVente(1_000_000, '1');

        $this->payer($depot, 'paiementTotal', 1_000_000)->call('denied');

        $this->assertCount(1, $this->push->transfers);
        $this->assertNotNull($depot->fresh()->push_incertain_at);
        $this->assertNonPaye($depot);

        // Push répond de nouveau, l'agent relance depuis une nouvelle modale.
        $this->push->noResponse = false;
        $this->payer($depot->fresh(), 'paiementTotal', 1_000_000)->call('denied');

        $this->assertCount(1, $this->push->transfers, 'Une relance a été envoyée malgré un virement au résultat inconnu.');
        $this->assertNonPaye($depot);
    }

    /**
     * Sort INCONNU au sens de Push::resultat() (pas de réponse, relecture indécise) :
     * même blocage qu'une absence de réponse, même si « data » est un tableau.
     */
    public function test_un_sort_inconnu_apres_relecture_bloque_aussi_le_depot(): void
    {
        $this->push->shouldBeUnknown = true;
        $depot = $this->depotVente(1_000_000, '1');

        $this->payer($depot, 'paiementTotal', 1_000_000)->call('denied');

        $this->assertCount(1, $this->push->transfers);
        $this->assertNotNull($depot->fresh()->push_incertain_at, "Un sort inconnu doit bloquer le depot-vente, pas le traiter comme un refus.");
        $this->assertNonPaye($depot);
    }

    /** Refus franc de Push : pas de blocage, le dépôt reste payable. */
    public function test_refus_franc_de_push_ne_bloque_pas_le_depot(): void
    {
        $this->push->shouldFail = true;
        $depot = $this->depotVente(1_000_000, '1');

        $this->payer($depot, 'paiementTotal', 1_000_000)->call('denied');

        $this->assertNull($depot->fresh()->push_incertain_at);
    }

    /** Un dépôt déjà réglé ne repart pas, même depuis une modale restée ouverte. */
    public function test_depot_deja_regle_ne_repart_pas(): void
    {
        $depot = $this->depotVente(1_000_000, '1');
        $composant = $this->payer($depot, 'paiementTotal', 1_000_000);

        // Réglé entre-temps depuis un autre onglet.
        $depot->forceFill(['status' => 1])->save();
        $composant->call('denied');

        $this->assertCount(0, $this->push->transfers);
    }
}
