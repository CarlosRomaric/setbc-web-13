<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::countCooperatives().
 *
 * Règles figées :
 *  - « created » = coopératives du périmètre de l'utilisateur (rôle DELEGATION
 *    => uniquement celles de sa délégation) ;
 *  - « active » = coopératives ayant au moins un achat (via leurs utilisateurs)
 *    sur une campagne en cours (state=1) de la spéculation en session ;
 *  - une coopérative n'est comptée qu'une seule fois.
 */
class CountCooperativesTest extends TestCase
{
    use DatabaseTransactions;

    /** Rend une coopérative « active » : achat via un de ses utilisateurs sur la campagne. */
    private function makeActive(Agribusiness $coop, Year $year): void
    {
        $coopUser = User::factory()->coop($coop)->create();
        Purchase::factory()->forYear($year)->byUser($coopUser)->create();
    }

    private function callFor(string $speculationSessionId): array
    {
        session(['speculation_id' => $speculationSessionId]);

        return (new StatsController())->countCooperatives()->getData(true);
    }

    public function test_role_delegation_compte_created_et_active_dans_son_perimetre(): void
    {
        $spec = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($spec)->create();

        // Délégation ciblée : 3 coopératives, dont 2 actives.
        $delegation = Delegation::factory()->create();
        $active1 = Agribusiness::factory()->forDelegation($delegation)->create();
        $active2 = Agribusiness::factory()->forDelegation($delegation)->create();
        Agribusiness::factory()->forDelegation($delegation)->create(); // créée mais inactive

        $this->makeActive($active1, $year);
        $this->makeActive($active2, $year);

        // Bruit : coopérative active dans une AUTRE délégation (ne doit pas compter).
        $otherDelegation = Delegation::factory()->create();
        $coopOther = Agribusiness::factory()->forDelegation($otherDelegation)->create();
        $this->makeActive($coopOther, $year);

        $this->actingAs(User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $delegation->id,
        ]));

        $data = $this->callFor($spec->id);

        $this->assertSame(3, $data['created']); // 3 coops de la délégation
        $this->assertSame(2, $data['active']);  // dont 2 avec un achat
    }

    public function test_active_exclut_les_campagnes_hors_speculation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $yearCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $yearCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $delegation = Delegation::factory()->create();
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();

        // Achat uniquement sur la campagne café.
        $this->makeActive($coop, $yearCafe);

        $this->actingAs(User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $delegation->id,
        ]));

        // Vue « cacao » : la coop existe (created=1) mais n'est pas active sur cacao.
        $data = $this->callFor($cacao->id);

        $this->assertSame(1, $data['created']);
        $this->assertSame(0, $data['active']);
    }
}
