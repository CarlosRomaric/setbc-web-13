<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\StatsService;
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

    /**
     * DELEGATION : tous les achats du jour des coopératives de SA délégation,
     * quel que soit le type d'acheteur. Une coopérative d'une autre délégation
     * reste dehors.
     */
    public function test_delegation_somme_les_poids_du_jour_de_sa_delegation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create();

        // Deux coopératives de la délégation : 2500 + 1500 = 4000 g.
        foreach ([2500, 1500] as $weight) {
            $coop = Agribusiness::factory()->forDelegation($delegation)->create();
            $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);
            $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
            $this->addBag($achat->id, $weight);
        }

        // Bruit : coopérative d'une AUTRE délégation (exclue).
        $autreCoop = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutre->id, 8000);

        $this->actingAs(User::factory()->create([
            'type' => 'DELEGATION',
            'agribusiness_id' => null,
            'delegation_id' => $delegation->id,
        ]));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (int) 4000 / 1000 = 4.0.
        $this->assertEquals(4.0, $data['result']);
    }

    /**
     * Garde-fou de PERFORMANCE : le nombre de requêtes ne dépend plus du nombre
     * d'achats du jour.
     *
     * L'ancienne version lançait une requête PAR ACHAT pour lire ses sacs (« N+1 ») :
     * avec 15 achats, plus de 15 requêtes ; un jour de pleine campagne, des
     * milliers. On compare donc 1 achat et 15 achats : le nombre de requêtes doit
     * être identique. Si quelqu'un réintroduit une boucle PHP, ce test casse.
     */
    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_d_achats(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);
        $admin = $this->adminUser();

        $compterLesRequetes = function () use ($admin): int {
            $admin->refresh();
            DB::flushQueryLog();
            DB::enableQueryLog();
            (new StatsService())->totalPurchaseWeightDayTons($admin, 'tout');
            $nombre = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $nombre;
        };

        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 1000);
        $avecUnAchat = $compterLesRequetes();

        for ($i = 0; $i < 14; $i++) {
            $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
            $this->addBag($achat->id, 1000);
        }
        $avecQuinzeAchats = $compterLesRequetes();

        $this->assertSame($avecUnAchat, $avecQuinzeAchats);
    }
}
