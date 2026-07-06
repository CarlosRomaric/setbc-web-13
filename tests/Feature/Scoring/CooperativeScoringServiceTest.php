<?php

namespace Tests\Feature\Scoring;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\User;
use App\Services\CooperativeScoringService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de CooperativeScoringService.
 *
 * Fige le comportement des méthodes de calcul de scoring extraites des commandes
 * cooperative:calculate-scoring et cooperative:calculate-scoring-by-id.
 *
 * Règles figées :
 *  - une « transaction » = un achat fait par un utilisateur de type DELEGUE
 *    rattaché à la coopérative (agribusiness_id) ;
 *  - les achats faits par d'autres coopératives ou par des non-DELEGUE sont ignorés.
 */
class CooperativeScoringServiceTest extends TestCase
{
    use DatabaseTransactions;

    private CooperativeScoringService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CooperativeScoringService();
    }

    /** Crée un délégué rattaché à une coopérative. */
    private function delegue(Agribusiness $coop): User
    {
        return User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);
    }

    public function test_number_of_transactions_ne_compte_que_les_delegues_de_la_coop(): void
    {
        $coop = Agribusiness::factory()->create();
        $delegue = $this->delegue($coop);

        Purchase::factory()->count(3)->byUser($delegue)->create();

        // Bruit : achat d'un délégué d'une AUTRE coopérative.
        $autreCoop = Agribusiness::factory()->create();
        Purchase::factory()->byUser($this->delegue($autreCoop))->create();

        // Bruit : achat d'un utilisateur de la coop mais NON délégué.
        $nonDelegue = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $coop->id,
        ]);
        Purchase::factory()->byUser($nonDelegue)->create();

        $this->assertSame(3, $this->service->getNumberOfTransactions($coop));
    }

    public function test_number_of_impacted_farmers_compte_les_producteurs_distincts(): void
    {
        $coop = Agribusiness::factory()->create();
        $delegue = $this->delegue($coop);

        $farmerA = Farmer::factory()->create();
        $farmerB = Farmer::factory()->create();

        // 2 achats pour A, 1 pour B => 2 producteurs impactés.
        Purchase::factory()->count(2)->byUser($delegue)->forFarmer($farmerA)->create();
        Purchase::factory()->byUser($delegue)->forFarmer($farmerB)->create();

        $this->assertSame(2, $this->service->getNumberOfImpactedFarmers($coop));
    }

    public function test_total_cash_amount_somme_les_montants_cash(): void
    {
        $coop = Agribusiness::factory()->create();
        $delegue = $this->delegue($coop);

        Purchase::factory()->byUser($delegue)->create(['cash_amount' => 1000]);
        Purchase::factory()->byUser($delegue)->create(['cash_amount' => 2500]);

        $this->assertEquals(3500, $this->service->getTotalCashAmount($coop));
    }

    public function test_regional_delegation_retourne_le_nom_ou_null(): void
    {
        $delegation = Delegation::factory()->create(['delegation_name' => 'DELEGATION CENTRE']);
        $coopAvec = Agribusiness::factory()->forDelegation($delegation)->create();
        $coopSans = Agribusiness::factory()->create(['delegation_id' => null]);

        $this->assertSame('DELEGATION CENTRE', $this->service->getRegionalDelegation($coopAvec));
        $this->assertNull($this->service->getRegionalDelegation($coopSans));
    }

    public function test_number_of_received_cards_selon_pos_id(): void
    {
        $coopAvecCarte = Agribusiness::factory()->create(['pos_id' => 'POS123']);
        $coopSansCarte = Agribusiness::factory()->create(['pos_id' => null]);

        $this->assertSame(1, $this->service->getNumberOfReceivedCards($coopAvecCarte));
        $this->assertSame(0, $this->service->getNumberOfReceivedCards($coopSansCarte));
    }

    public function test_normalize_borne_le_resultat_et_gere_min_egal_max(): void
    {
        // Cas normal : (7 - 2) / (12 - 2) = 0.5
        $this->assertSame(0.5, $this->service->normalize(7, 2, 12));

        // Cas dégénéré : min == max => 0 (évite la division par zéro).
        $this->assertSame(0, $this->service->normalize(5, 5, 5));
    }

    public function test_build_scoring_data_assemble_les_kpi_et_gere_les_overrides(): void
    {
        $coop = Agribusiness::factory()->create();
        $delegue = $this->delegue($coop);
        Purchase::factory()->count(2)->byUser($delegue)->create();

        // Sans override : activity_calendar vaut [] par défaut.
        $data = $this->service->buildScoringData($coop);

        $this->assertSame($coop->reference, $data['agribusiness_reference']);
        $this->assertSame(2, $data['number_of_transactions']);
        $this->assertSame([], $data['activity_calendar']);
        $this->assertArrayHasKey('calculated_at', $data);

        // Avec override : activity_calendar est remplacé, sans changer les KPI.
        $data = $this->service->buildScoringData($coop, ['activity_calendar' => ['2026-01-01' => 3]]);

        $this->assertSame(['2026-01-01' => 3], $data['activity_calendar']);
        $this->assertSame(2, $data['number_of_transactions']);
    }

    public function test_calculate_score_applique_les_poids_attendus(): void
    {
        // Données au maximum de chaque borne => chaque sous-score = 100.
        $data = [
            'number_of_transactions' => 10,
            'number_of_transaction_days' => 10,
            'number_of_impacted_farmers' => 10,
            'push_payment_ratio' => ['ratio' => 100],
            'total_push_amount' => 1000,
        ];

        $minMax = [
            'transactions_per_day' => ['min' => 0, 'max' => 1], // 10/10 = 1 => normalisé à 1 => 100
            'transaction_days' => ['min' => 0, 'max' => 10],
            'impacted_farmers' => ['min' => 0, 'max' => 10],
            'push_ratio' => ['min' => 0, 'max' => 100],
            'push_amount' => ['min' => 0, 'max' => 1000],
        ];

        $result = $this->service->calculateScore($data, $minMax);

        // Tous les sous-scores à 100, pondérés (0.25+0.20+0.20+0.20+0.15 = 1) => total 100.
        $this->assertSame(100.0, $result['total']);
        $this->assertSame(100.0, $result['metrics']['transactions_per_day']);
        $this->assertSame(100.0, $result['metrics']['push_amount']);
    }
}
