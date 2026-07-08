<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Farmer;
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
 * Test de caractérisation de StatsController::calculateAchatAttendue().
 *
 * Règle figée : taux d'achat attendu (%) = poids acheté (SUM purchase_items.weight)
 * / quota attendu (SUM quota_farmers.quota) * 100, sur la/les campagne(s) active(s),
 * dans le périmètre du rôle. 0 si aucune campagne active ou quota attendu = 0.
 */
class ExpectedPurchaseRateStatsTest extends TestCase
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

    private function addQuota(string $farmerId, string $yearId, float $quota): void
    {
        DB::table('quota_farmers')->insert([
            'id' => (string) Str::uuid(),
            'farmer_id' => $farmerId,
            'year_id' => $yearId,
            'quota' => $quota,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_profil_cooperative_ratio_achat_sur_quota_en_pourcentage(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Quota attendu de la coop : 1000 kg.
        $farmer = Farmer::factory()->forAgribusiness($coop)->create();
        $this->addQuota($farmer->id, $current->id, 1000);

        // Achat réalisé de la coop : 250 kg => 250 / 1000 * 100 = 25 %.
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 250);

        // Utilisateur coopérative (hors ADMIN/DELEGATION) => périmètre = sa coop.
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateAchatAttendue()->getData(true);

        $this->assertEquals(25, $data['result']);
    }

    public function test_profil_admin_agrege_globalement(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        // Deux coops : quotas 600 + 400 = 1000 ; achats 100 + 400 = 500 => 50 %.
        $coopA = Agribusiness::factory()->create();
        $delegueA = User::factory()->coop($coopA)->create(['type' => 'delegue']);
        $farmerA = Farmer::factory()->forAgribusiness($coopA)->create();
        $this->addQuota($farmerA->id, $current->id, 600);
        $achatA = Purchase::factory()->byUser($delegueA)->forYear($current)->create();
        $this->addBag($achatA->id, 100);

        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);
        $farmerB = Farmer::factory()->forAgribusiness($coopB)->create();
        $this->addQuota($farmerB->id, $current->id, 400);
        $achatB = Purchase::factory()->byUser($delegueB)->forYear($current)->create();
        $this->addBag($achatB->id, 400);

        // Profil ADMINISTRATEUR => agrégat global.
        $admin = User::factory()->create(['type' => 'ADMINISTRATEUR']);
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);
        DB::table('role_user')->insert([
            'role_id' => $role->id, 'user_id' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin);
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateAchatAttendue()->getData(true);

        $this->assertEquals(50, $data['result']);
    }
}
