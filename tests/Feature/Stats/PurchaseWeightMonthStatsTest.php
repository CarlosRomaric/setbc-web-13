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
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeightMonth().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats du MOIS
 * courant (YEAR/MONTH de created_at) sur la/les campagne(s) active(s), en tonnes
 * arrondies à 3 décimales (/1000).
 *
 * NB : la branche « coopérative » (else) exécute la requête mais n'affecte pas son
 * résultat → elle renvoie 0. Ce chemin n'est PAS exposé par le dashboard aux rôles
 * coopérative (admin/adg/superviseur) : la card « Total acheté du mois » leur est
 * masquée (cf. backend/dashboard/index.blade.php, condition en tête de section).
 * Comportement conservé tel quel par la refacto (aucun changement de comportement).
 */
class PurchaseWeightMonthStatsTest extends TestCase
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

    public function test_admin_somme_les_poids_du_mois_courant(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achats du mois courant : 6000 + 1000 = 7000 g.
        $achatMois = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatMois->id, 6000);
        $this->addBag($achatMois->id, 1000);

        // Bruit : achat d'un autre mois/année (exclu par le filtre YEAR/MONTH).
        $achatVieux = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => Carbon::create(2020, 1, 15)]);
        $this->addBag($achatVieux->id, 9999);

        $this->actingAs($this->adminUser());
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

        // round(7000 / 1000, 3) = 7.0.
        $this->assertEquals(7.0, $data['result']);
    }

    public function test_branche_cooperative_renvoie_zero_chemin_non_expose(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Des achats bien réels du mois courant...
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 5000);

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

        // La branche coopérative n'affecte pas le résultat => 0 (chemin non exposé au dashboard).
        $this->assertEquals(0, $data['result']);
    }
}
