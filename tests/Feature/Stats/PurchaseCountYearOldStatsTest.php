<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchaseYearOld().
 *
 * Compte le nombre d'achats d'une campagne passée précise ($yearId de la route).
 * Périmètre : CONSEIL/AUTRES => coop consultée (session) ou global ; DELEGATION =>
 * sa délégation ; autres (coopérative) => délégués de sa coop.
 *
 * Toutes les branches filtrent bien sur la campagne demandée (correctif du bug
 * historique où la branche « coopérative » retombait sur la campagne en cours).
 */
class PurchaseCountYearOldStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_conseil_consultant_une_coop_compte_les_achats_de_la_campagne_passee(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        // Campagne en cours requise par le constructeur.
        Year::factory()->current()->forSpeculation($cacao)->create();
        $cible = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 achats sur la campagne passée ciblée.
        Purchase::factory()->count(3)->byUser($delegue)->forYear($cible)->create();

        // Bruit : autre coop sur la même campagne (exclue par agribusiness_id session).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        Purchase::factory()->byUser($autreDelegue)->forYear($cible)->create();

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id]);

        $data = (new StatsController())->calculateTotalPurchaseYearOld($cible->id)->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    public function test_user_cooperative_compte_les_achats_delegues_de_la_campagne_passee(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        // Campagne en cours (bruit : ne doit PAS être comptée après correctif).
        $courante = Year::factory()->current()->forSpeculation($cacao)->create();
        $cible = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 5 achats sur la campagne EN COURS (exclus), 2 sur la campagne passée ciblée.
        Purchase::factory()->count(5)->byUser($delegue)->forYear($courante)->create();
        Purchase::factory()->count(2)->byUser($delegue)->forYear($cible)->create();

        // Utilisateur coopérative (branche par défaut), sans coop en session.
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));

        $data = (new StatsController())->calculateTotalPurchaseYearOld($cible->id)->getData(true);

        // Correctif : compte bien la campagne passée ciblée (2), pas la campagne en cours.
        $this->assertEquals(2, $data['result']);
    }
}
