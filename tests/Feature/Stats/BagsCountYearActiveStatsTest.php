<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalnumberBagsYearActive().
 *
 * Règles figées :
 *  - un « sac » = un code distinct de purchase_items (COUNT DISTINCT code) ;
 *  - périmètre déterminé par : agribusiness_id (query param ou session) prioritaire,
 *    sinon la coopérative de l'admin/adg/superviseur, sinon la délégation du profil ;
 *  - filtre campagne : session('speculation_id') != 'tout' => campagne sélectionnée
 *    en cours (purchases.year_id = année sélectionnée) ; 'tout' => toutes les
 *    campagnes actives (years.state = 1).
 *
 * NB : la méthode d'origine construisait un premier `$query` (PurchaseItem::query…)
 * JAMAIS utilisé — code mort supprimé lors de l'extraction. Ce test fige la sortie
 * réellement produite (le second calcul, `$totalBags`), inchangée par le nettoyage.
 */
class BagsCountYearActiveStatsTest extends TestCase
{
    use DatabaseTransactions;

    private function adminOf(Agribusiness $coop): User
    {
        $user = User::factory()->coop($coop)->create();
        $role = Role::firstOrCreate(['name' => 'ADMIN. COOPERATIVE']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function addBag(string $purchaseId, string $code): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchaseId,
            'code' => $code,
            'weight' => 60,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_agribusiness_explicite_compte_les_codes_de_la_campagne_en_cours(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 codes sur la campagne en cours...
        $achatCourant = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        foreach (['A1', 'A2', 'A3'] as $code) {
            $this->addBag($achatCourant->id, $code);
        }
        // ...2 codes sur une campagne passée (exclus).
        $achatPasse = Purchase::factory()->byUser($delegue)->forYear($past)->create();
        foreach (['P1', 'P2'] as $code) {
            $this->addBag($achatPasse->id, $code);
        }

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBagsYearActive(request())->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    public function test_tout_compte_toutes_les_campagnes_actives(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $currentCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $currentCafe = Year::factory()->current()->forSpeculation($cafe)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 codes cacao (actif) + 2 codes café (actif) => comptés sous 'tout'.
        $achatCacao = Purchase::factory()->byUser($delegue)->forYear($currentCacao)->create();
        foreach (['A1', 'A2', 'A3'] as $code) {
            $this->addBag($achatCacao->id, $code);
        }
        $achatCafe = Purchase::factory()->byUser($delegue)->forYear($currentCafe)->create();
        foreach (['B1', 'B2'] as $code) {
            $this->addBag($achatCafe->id, $code);
        }
        // 4 codes sur campagne passée (exclus car state != 1).
        $achatPasse = Purchase::factory()->byUser($delegue)->forYear($past)->create();
        foreach (['P1', 'P2', 'P3', 'P4'] as $code) {
            $this->addBag($achatPasse->id, $code);
        }

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalnumberBagsYearActive(request())->getData(true);

        // 3 cacao + 2 café = 5 (les campagnes actives).
        $this->assertEquals(5, $data['result']);
    }

    public function test_admin_coop_sans_agribusiness_utilise_sa_cooperative(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 codes pour la coop de l'admin...
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        foreach (['A1', 'A2', 'A3'] as $code) {
            $this->addBag($achat->id, $code);
        }
        // ...2 codes pour une AUTRE coop (exclus).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        foreach (['X1', 'X2'] as $code) {
            $this->addBag($achatAutre->id, $code);
        }

        $this->actingAs($admin);
        session(['speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBagsYearActive(request())->getData(true);

        $this->assertEquals(3, $data['result']);
    }
}
