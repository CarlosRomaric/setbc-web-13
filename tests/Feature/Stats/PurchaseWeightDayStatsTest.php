<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeightDay().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats créés
 * AUJOURD'HUI sur la/les campagne(s) active(s), restituée en /1000 après cast (int).
 * Périmètre : admin/dev/panelys => global ; DELEGATION => sa délégation ;
 * autres (coopérative) => tous les utilisateurs de sa coopérative.
 */
class PurchaseWeightDayStatsTest extends TestCase
{
    use DatabaseTransactions;

    private function addBag(string $purchaseId, float $weight): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchaseId,
            'code' => (string) Str::uuid(),
            'weight' => $weight,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create(['type' => 'ADMIN']);
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_user_cooperative_somme_les_poids_du_jour_de_sa_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achat du jour : 5500 + 4200 = 9700 g.
        $achatJour = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatJour->id, 5500);
        $this->addBag($achatJour->id, 4200);

        // Bruit : achat d'hier (exclu par le filtre du jour).
        $achatHier = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => Carbon::yesterday()]);
        $this->addBag($achatHier->id, 3000);

        // Bruit : achat du jour d'une autre coop (exclu).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutre->id, 2000);

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (int) 9700 / 1000 = 9.7.
        $this->assertEquals(9.7, $data['result']);
    }

    public function test_admin_somme_les_poids_du_jour_global(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achat du jour : 6000 + 1000 = 7000 g.
        $achatJour = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatJour->id, 6000);
        $this->addBag($achatJour->id, 1000);

        // Bruit : achat d'hier (exclu).
        $achatHier = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => Carbon::yesterday()]);
        $this->addBag($achatHier->id, 5000);

        $this->actingAs($this->adminUser());
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (int) 7000 / 1000 = 7.0.
        $this->assertEquals(7.0, $data['result']);
    }
}
