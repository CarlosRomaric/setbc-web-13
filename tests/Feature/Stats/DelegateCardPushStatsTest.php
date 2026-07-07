<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::total_purchase_delegue_carte().
 *
 * Règle figée (branche par défaut, hors admin coopérative) :
 *  - somme des `amount_push` de tous les achats de la campagne sélectionnée.
 */
class DelegateCardPushStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_somme_les_amount_push_de_la_campagne_selectionnee(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        // Achats sur la campagne courante : 1000 + 500 = 1500 de push.
        Purchase::factory()->forYear($year)->create(['amount_push' => 1000]);
        Purchase::factory()->forYear($year)->create(['amount_push' => 500]);

        // Bruit : achat sur une autre campagne (exclu).
        $otherYear = Year::factory()->past()->forSpeculation($cacao)->create();
        Purchase::factory()->forYear($otherYear)->create(['amount_push' => 999]);

        // Utilisateur sans rôle « ADMIN. COOPERATIVE » => branche par défaut.
        $this->actingAs(User::factory()->create(['type' => 'AUTRES']));

        $total = (new StatsController())->total_purchase_delegue_carte();

        $this->assertEquals(1500, $total);
    }
}
