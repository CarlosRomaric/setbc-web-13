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
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateAmountPaidInCash().
 *
 * Règle figée : somme des `cash_amount` (paiement espèces) des achats, formatée
 * via format_amount, selon le profil :
 *  - admin coopérative : achats des DÉLÉGUÉS (users.type = 'delegue') de la coop,
 *    campagne(s) active(s) ;
 *  - DELEGATION : achats des coops de la délégation (SANS filtre de type),
 *    campagne(s) active(s) ;
 *  - profil global (ni admin, ni coop consultée, ni DELEGATION, ni CONSEIL) :
 *    agrégat de toutes les campagnes actives (years.state = 1).
 */
class CashPaidStatsTest extends TestCase
{
    use DatabaseTransactions;

    /** Crée un admin coopérative (rôle « ADMIN. COOPERATIVE ») rattaché à la coop. */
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

    public function test_admin_coop_somme_le_cash_des_delegues_de_sa_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achats espèces d'un délégué de la coop : 1000 + 500 = 1500.
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['cash_amount' => 1000]);
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['cash_amount' => 500]);

        // Bruit : membre non délégué de la coop => exclu (filtre type = 'delegue').
        $nonDelegue = User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']);
        Purchase::factory()->byUser($nonDelegue)->forYear($current)->create(['cash_amount' => 8888]);

        // Bruit : délégué mais campagne passée (state != 1) => exclu.
        Purchase::factory()->byUser($delegue)->forYear($past)->create(['cash_amount' => 7777]);

        $this->actingAs($admin);
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateAmountPaidInCash()->getData(true);

        // format_amount(1500) = "1 500".
        $this->assertEquals('1 500', $data['result']);
    }

    public function test_delegation_somme_le_cash_des_coops_de_la_delegation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create();
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achats espèces d'une coop de la délégation : 2000 + 1000 = 3000.
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['cash_amount' => 2000]);
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['cash_amount' => 1000]);

        // Bruit : coop HORS délégation => exclue.
        $coopHors = Agribusiness::factory()->create();
        $delegueHors = User::factory()->coop($coopHors)->create(['type' => 'delegue']);
        Purchase::factory()->byUser($delegueHors)->forYear($current)->create(['cash_amount' => 5555]);

        // Bruit : campagne passée (state != 1) => exclue.
        Purchase::factory()->byUser($delegue)->forYear($past)->create(['cash_amount' => 9999]);

        $this->actingAs(User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $delegation->id]));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateAmountPaidInCash()->getData(true);

        // format_amount(3000) = "3 000".
        $this->assertEquals('3 000', $data['result']);
    }

    public function test_profil_global_agrege_le_cash_de_toutes_les_campagnes_actives(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        // Achats espèces sur la campagne active : 4000 + 1000 = 5000.
        Purchase::factory()->forYear($current)->create(['cash_amount' => 4000]);
        Purchase::factory()->forYear($current)->create(['cash_amount' => 1000]);

        // Bruit : campagne passée (state != 1) => exclue.
        Purchase::factory()->forYear($past)->create(['cash_amount' => 9999]);

        // Profil sans coop, ni DELEGATION, ni CONSEIL, sans coop consultée => agrégat global.
        $this->actingAs(User::factory()->create(['type' => 'AUTRES']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateAmountPaidInCash()->getData(true);

        // format_amount(5000) = "5 000".
        $this->assertEquals('5 000', $data['result']);
    }
}
