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
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchaseDelegateCard().
 *
 * Règle figée : somme des `amount_push` (montant crédité sur carte) des achats
 * PAYÉS (status = 'PAYE'), formatée via format_amount, selon le profil :
 *  - admin coopérative : achats des DÉLÉGUÉS (users.type = 'delegue') de la coop,
 *    spéculation 'tout' => toutes les campagnes actives (years.state = 1) ;
 *  - profil global (ni admin coop, ni CONSEIL, pas de coop consultée) : tous les
 *    achats PAYÉS de la campagne sélectionnée (this->year_id).
 */
class DelegateCardPaidStatsTest extends TestCase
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

    public function test_admin_coop_somme_les_push_payes_des_delegues_de_sa_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achats PAYÉS d'un délégué de la coop : 1000 + 500 = 1500 de push.
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['status' => 'PAYE', 'amount_push' => 1000]);
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['status' => 'PAYE', 'amount_push' => 500]);

        // Bruit : même délégué mais achat NON payé (exclu).
        Purchase::factory()->byUser($delegue)->forYear($current)->create(['status' => 'EN_ATTENTE', 'amount_push' => 9999]);

        // Bruit : utilisateur de la coop non délégué (type COOPERATIVE) => exclu.
        $nonDelegue = User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']);
        Purchase::factory()->byUser($nonDelegue)->forYear($current)->create(['status' => 'PAYE', 'amount_push' => 8888]);

        // Bruit : délégué mais campagne passée (years.state != 1) => exclu.
        Purchase::factory()->byUser($delegue)->forYear($past)->create(['status' => 'PAYE', 'amount_push' => 7777]);

        $this->actingAs($admin);
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseDelegateCard()->getData(true);

        // format_amount(1500) = "1 500".
        $this->assertEquals('1 500', $data['result']);
    }

    public function test_profil_global_somme_tous_les_push_payes_de_la_campagne(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        // Achats PAYÉS de la campagne courante : 2000 + 3000 = 5000.
        Purchase::factory()->forYear($current)->create(['status' => 'PAYE', 'amount_push' => 2000]);
        Purchase::factory()->forYear($current)->create(['status' => 'PAYE', 'amount_push' => 3000]);

        // Bruit : achat NON payé (exclu).
        Purchase::factory()->forYear($current)->create(['status' => 'EN_ATTENTE', 'amount_push' => 7777]);

        // Bruit : achat PAYÉ mais campagne passée (year_id != campagne sélectionnée) => exclu.
        Purchase::factory()->forYear($past)->create(['status' => 'PAYE', 'amount_push' => 9999]);

        // Profil sans coopérative, non CONSEIL, sans coop consultée => branche globale.
        $this->actingAs(User::factory()->create(['type' => 'AUTRES']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseDelegateCard()->getData(true);

        // format_amount(5000) = "5 000".
        $this->assertEquals('5 000', $data['result']);
    }
}
