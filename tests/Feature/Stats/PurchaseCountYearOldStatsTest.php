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
 * ⚠️ BUG LATENT FIGÉ : la branche « coopérative » filtre sur $this->year_id, qui
 * n'est PAS réaffecté dans cette méthode et garde donc la campagne EN COURS (posée
 * par le constructeur), au lieu de la campagne passée demandée. Ce test gèle ce
 * comportement existant tel quel (la refacto ne doit rien changer) — un correctif
 * éventuel fera l'objet d'un ticket séparé.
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

    public function test_user_cooperative_utilise_la_campagne_en_cours_bug_fige(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        // Campagne EN COURS (celle réellement comptée à cause du bug).
        $courante = Year::factory()->current()->forSpeculation($cacao)->create();
        $cible = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 5 achats sur la campagne EN COURS, 2 sur la campagne passée ciblée.
        Purchase::factory()->count(5)->byUser($delegue)->forYear($courante)->create();
        Purchase::factory()->count(2)->byUser($delegue)->forYear($cible)->create();

        // Utilisateur coopérative (branche par défaut), sans coop en session.
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));

        $data = (new StatsController())->calculateTotalPurchaseYearOld($cible->id)->getData(true);

        // BUG figé : compte la campagne EN COURS (5), pas la campagne passée ciblée (2).
        $this->assertEquals(5, $data['result']);
    }
}
