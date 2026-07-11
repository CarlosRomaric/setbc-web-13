<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation des statistiques de stock/chargement de StatsController :
 *  - calculateTotalStockLoaded()   : somme des poids chargés (tonnes) sur la campagne en cours ;
 *  - calculateNumberOfChargements(): nombre de chargements « Terminé » sur la campagne en cours ;
 *  - calculateTotalChargementWeight(): volume chargé « Terminé » (tonnes, formaté).
 *
 * Règles figées :
 *  - périmètre = campagne en cours (year.state = 1) de la coopérative de l'utilisateur ;
 *  - calculateTotalStockLoaded ne filtre PAS sur le statut ; les deux autres exigent status = 'Terminé' ;
 *  - poids stockés en grammes, restitués en tonnes (/1000).
 */
class StockChargementStatsTest extends TestCase
{
    use DatabaseTransactions;

    /** Prépare une coopérative, sa campagne en cours et 2 chargements (1 Terminé, 1 En attente). */
    private function seedAndActAs(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Chargement terminé : item de 5000 g.
        $done = Chargement::create([
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'speculation_id' => $cacao->id,
            'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $done->id, 'weight' => 5000]);

        // Chargement en attente : item de 3000 g (compté par le stock total, pas par les « Terminé »).
        $pending = Chargement::create([
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'speculation_id' => $cacao->id,
            'status' => 'En attente',
        ]);
        ChargementItem::create(['chargement_id' => $pending->id, 'weight' => 3000]);

        $this->actingAs($delegue);
    }

    public function test_total_stock_loaded_somme_tous_les_chargements_de_la_campagne(): void
    {
        $this->seedAndActAs();

        $data = (new StatsController())->calculateTotalStockLoaded()->getData(true);

        // 5000 + 3000 = 8000 g => 8.000 tonnes (aucun filtre de statut).
        $this->assertEquals(8.0, $data['result']);
    }

    public function test_number_of_chargements_ne_compte_que_les_termines(): void
    {
        $this->seedAndActAs();

        $data = (new StatsController())->calculateNumberOfChargements()->getData(true);

        // Un seul chargement « Terminé ».
        $this->assertEquals(1, $data['result']);
    }

    public function test_filtre_speculation_du_dashboard_exclut_les_autres_speculations(): void
    {
        // Deux campagnes en cours : Cacao et Café.
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $yearCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $yearCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 5000 g chargés sur Cacao, 9000 g sur Café.
        $chargementCacao = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $yearCacao->id,
            'speculation_id' => $cacao->id, 'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $chargementCacao->id, 'weight' => 5000]);

        $chargementCafe = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $yearCafe->id,
            'speculation_id' => $cafe->id, 'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $chargementCafe->id, 'weight' => 9000]);

        $this->actingAs($delegue);

        // Le dashboard positionne la spéculation sélectionnée en session.
        session(['speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalStockLoaded()->getData(true);

        // Vue « Cacao » : seuls les 5000 g cacao comptent (le café est exclu) => 5.000 t.
        $this->assertEquals(5.0, $data['result']);
    }

    public function test_total_chargement_weight_ne_somme_que_les_termines(): void
    {
        $this->seedAndActAs();

        $data = (new StatsController())->calculateTotalChargementWeight()->getData(true);

        // 5000 g (Terminé uniquement) => '5.000' tonnes formaté.
        $this->assertSame('5.000', $data['result']);
    }
}
