<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::countImpactedFarmers().
 *
 * Règles figées :
 *  - périmètre = campagnes actives (state=1) de la spéculation en session
 *    ('speculation_id' ; « tout » = toutes spéculations) ;
 *  - producteur « impacté » = a au moins un achat sur ces campagnes ;
 *  - kyc (varchar) : -1/0/1 => « avec carte » ; -2 => « pré-enregistré » ;
 *    NULL ou '' assimilés à 0 => « avec carte » ; autres valeurs => exclus ;
 *  - comptage DISTINCT par producteur (plusieurs achats = 1) ;
 *  - rôle DELEGATION => restreint aux coopératives de sa délégation.
 */
class CountImpactedFarmersTest extends TestCase
{
    use DatabaseTransactions;

    private function callFor(string $speculationSessionId): array
    {
        session(['speculation_id' => $speculationSessionId]);

        return (new StatsController())->countImpactedFarmers()->getData(true);
    }

    private function purchaseForFarmerWithKyc(?string $kyc, Year $year): Farmer
    {
        $farmer = Farmer::factory()->create(['kyc' => $kyc]);
        Purchase::factory()->forFarmer($farmer)->forYear($year)->create();

        return $farmer;
    }

    public function test_classe_les_producteurs_selon_le_kyc_et_traite_null_et_vide_comme_avec_carte(): void
    {
        $this->actingAs(User::factory()->create(['type' => 'ADMIN']));

        $spec = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($spec)->create();

        // « avec carte » : -1, 0, 1, NULL, '' (5 producteurs)
        $this->purchaseForFarmerWithKyc('1', $year);
        $this->purchaseForFarmerWithKyc('0', $year);
        $this->purchaseForFarmerWithKyc('-1', $year);
        $this->purchaseForFarmerWithKyc(null, $year);
        $this->purchaseForFarmerWithKyc('', $year);

        // « pré-enregistré » : -2 (1 producteur)
        $this->purchaseForFarmerWithKyc('-2', $year);

        // exclu : kyc inconnu (ex. '2')
        $this->purchaseForFarmerWithKyc('2', $year);

        // même producteur, 2 achats => compté une seule fois
        $repeat = $this->purchaseForFarmerWithKyc('1', $year);
        Purchase::factory()->forFarmer($repeat)->forYear($year)->create();

        $data = $this->callFor($spec->id);

        $this->assertSame(6, $data['with_card']);      // 5 + le producteur répété
        $this->assertSame(1, $data['pre_registered']);
        $this->assertSame(7, $data['unique_transacted']);
    }

    public function test_filtre_par_speculation_en_cours(): void
    {
        $this->actingAs(User::factory()->create(['type' => 'ADMIN']));

        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $yearCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $yearCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $this->purchaseForFarmerWithKyc('1', $yearCacao);  // compte pour cacao
        $this->purchaseForFarmerWithKyc('1', $yearCafe);   // ne doit PAS compter pour cacao

        $data = $this->callFor($cacao->id);

        $this->assertSame(1, $data['with_card']);
        $this->assertSame(1, $data['unique_transacted']);
    }

    public function test_campagne_passee_exclue(): void
    {
        $this->actingAs(User::factory()->create(['type' => 'ADMIN']));

        $spec = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($spec)->create();
        $past = Year::factory()->past()->forSpeculation($spec)->create();

        $this->purchaseForFarmerWithKyc('1', $current);
        $this->purchaseForFarmerWithKyc('1', $past); // campagne state != 1 => ignorée

        $data = $this->callFor($spec->id);

        $this->assertSame(1, $data['with_card']);
    }

    public function test_role_delegation_restreint_a_sa_delegation(): void
    {
        $spec = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($spec)->create();

        // Délégation ciblée : coopérative A + achat d'un producteur via un user de A.
        $delegation = Delegation::factory()->create();
        $coopA = Agribusiness::factory()->forDelegation($delegation)->create();
        $userA = User::factory()->coop($coopA)->create();
        $farmerIn = Farmer::factory()->create(['kyc' => '1']);
        Purchase::factory()->forFarmer($farmerIn)->forYear($year)->byUser($userA)->create();

        // Autre délégation : ne doit PAS compter.
        $otherDelegation = Delegation::factory()->create();
        $coopB = Agribusiness::factory()->forDelegation($otherDelegation)->create();
        $userB = User::factory()->coop($coopB)->create();
        $farmerOut = Farmer::factory()->create(['kyc' => '1']);
        Purchase::factory()->forFarmer($farmerOut)->forYear($year)->byUser($userB)->create();

        // Auth = user DELEGATION dont le périmètre est la délégation ciblée (UUID).
        $this->actingAs(User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $delegation->id,
        ]));

        $data = $this->callFor($spec->id);

        $this->assertSame(1, $data['with_card']);
        $this->assertSame(1, $data['unique_transacted']);
    }
}
