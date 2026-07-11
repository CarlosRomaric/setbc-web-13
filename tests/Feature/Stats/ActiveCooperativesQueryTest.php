<?php

namespace Tests\Feature\Stats;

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
 * Test de caractérisation de Agribusiness::activeInCurrentCampaignsQuery().
 *
 * Règles figées :
 *  - « coopérative active » = a au moins un achat sur les campagnes en cours
 *    (state=1) de la spéculation (INNER joinSub => les inactives sont exclues) ;
 *  - premier achat par coop via ROW_NUMBER() (reference + date du plus ancien) ;
 *  - période (startDate/endDate) bornée sur purchases.created_at ;
 *  - périmètre par rôle : ADMIN/DEV/PANELYS = tout ; DELEGATION = sa délégation ;
 *    user coop = sa coopérative.
 */
class ActiveCooperativesQueryTest extends TestCase
{
    use DatabaseTransactions;

    private function adminUser(): User
    {
        $user = User::factory()->create(['type' => 'ADMIN']);
        $role = Role::create(['name' => 'ADMINISTRATEUR']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Crée un achat pour une coopérative (via un user coop) à une date donnée. */
    private function purchaseFor(Agribusiness $coop, Year $year, string $reference, string $createdAt): void
    {
        $coopUser = User::factory()->coop($coop)->create();
        Purchase::factory()
            ->forYear($year)
            ->byUser($coopUser)
            ->create(['reference' => $reference, 'created_at' => $createdAt]);
    }

    public function test_ne_retient_que_les_coops_actives_et_expose_le_premier_achat(): void
    {
        $admin = $this->adminUser();
        $spec = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($spec)->create();

        $coopA = Agribusiness::factory()->create(['name' => 'Alpha']);
        $coopB = Agribusiness::factory()->create(['name' => 'Beta']);
        Agribusiness::factory()->create(['name' => 'Gamma']); // aucune vente => inactive

        // coopA : 2 achats, le plus ancien = A-FIRST (2026-01-10).
        $this->purchaseFor($coopA, $year, 'A-SECOND', '2026-02-10 09:00:00');
        $this->purchaseFor($coopA, $year, 'A-FIRST', '2026-01-10 09:00:00');
        $this->purchaseFor($coopB, $year, 'B-ONLY', '2026-01-15 09:00:00');

        $rows = Agribusiness::activeInCurrentCampaignsQuery($admin, $spec->id)->get();

        $this->assertCount(2, $rows); // Gamma exclue
        $this->assertEqualsCanonicalizing(['Alpha', 'Beta'], $rows->pluck('name')->all());

        $alpha = $rows->firstWhere('name', 'Alpha');
        $this->assertSame('A-FIRST', $alpha->first_purchase_reference);
    }

    public function test_borne_la_periode(): void
    {
        $admin = $this->adminUser();
        $spec = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($spec)->create();

        $inRange = Agribusiness::factory()->create(['name' => 'Dans']);
        $outRange = Agribusiness::factory()->create(['name' => 'Hors']);

        $this->purchaseFor($inRange, $year, 'IN', '2026-03-15 09:00:00');
        $this->purchaseFor($outRange, $year, 'OUT', '2026-05-20 09:00:00'); // hors fenêtre

        $rows = Agribusiness::activeInCurrentCampaignsQuery($admin, $spec->id, '2026-03-01', '2026-03-31')->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Dans', $rows->first()->name);
    }

    public function test_filtre_par_speculation(): void
    {
        $admin = $this->adminUser();
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $yearCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $yearCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $coopCacao = Agribusiness::factory()->create(['name' => 'Cacao coop']);
        $coopCafe = Agribusiness::factory()->create(['name' => 'Cafe coop']);
        $this->purchaseFor($coopCacao, $yearCacao, 'C1', '2026-01-10 09:00:00');
        $this->purchaseFor($coopCafe, $yearCafe, 'C2', '2026-01-10 09:00:00');

        $rows = Agribusiness::activeInCurrentCampaignsQuery($admin, $cacao->id)->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Cacao coop', $rows->first()->name);
    }

    public function test_scoping_delegation(): void
    {
        $spec = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($spec)->create();

        $delegation = Delegation::factory()->create();
        $coopIn = Agribusiness::factory()->forDelegation($delegation)->create(['name' => 'InDeleg']);
        $coopOut = Agribusiness::factory()->create(['name' => 'OutDeleg']); // autre/nulle délégation

        $this->purchaseFor($coopIn, $year, 'IN', '2026-01-10 09:00:00');
        $this->purchaseFor($coopOut, $year, 'OUT', '2026-01-10 09:00:00');

        $delegUser = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $delegation->id,
        ]);

        $rows = Agribusiness::activeInCurrentCampaignsQuery($delegUser, $spec->id)->get();

        $this->assertCount(1, $rows);
        $this->assertSame('InDeleg', $rows->first()->name);
    }
}
