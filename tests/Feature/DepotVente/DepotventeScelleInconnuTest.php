<?php

namespace Tests\Feature\DepotVente;

use App\Http\Controllers\API\DepotventeController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Sealed;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Régression : un dépôt vente sur un scellé absent de la base plantait APRÈS
 * avoir créé l'achat, laissant un achat « DV-… » sans ligne dans depotventes
 * (constaté en prod le 08/09/2026, DV-607-919 et DV-231-920, MAN).
 */
class DepotventeScelleInconnuTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();
        Bus::fake();
        config(['sealeds.campaign_codes' => ['2324', '2425', '2526', '2627', '2728']]);
    }

    private function deposer(string $code): Purchase
    {
        $delegation = Delegation::factory()->create(['identifier' => '13']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $user = User::factory()->coop($coop)->create();
        $farmer = Farmer::factory()->forAgribusiness($coop)->create();

        // store() prend la PREMIÈRE spéculation « Cacao » et sa campagne active.
        $speculation = Speculation::where('speculation_name', 'Cacao')->first()
            ?? Speculation::factory()->cacao()->create();
        if (! Year::where('speculation_id', $speculation->id)->where('state', '1')->exists()) {
            Year::factory()->forSpeculation($speculation)->current()->create();
        }

        $request = Request::create('/api/v1/depotvente/store', 'POST', [
            'id' => (string) Str::uuid(),
            'farmer_id' => $farmer->id,
            'weights' => json_encode([['code' => $code, 'weight' => 62]]),
            'latitude' => 0,
            'longitude' => 0,
        ]);
        $request->setUserResolver(fn () => $user);

        $response = (new DepotventeController())->store($request);
        $this->assertSame(200, $response->getStatusCode());

        return Purchase::where('reference_synchro', $request->input('id'))->firstOrFail();
    }

    public function test_un_scelle_absent_au_code_valide_ne_fait_plus_echouer_le_depot_vente(): void
    {
        $purchase = $this->deposer('13272899990201');

        $this->assertTrue(Depotvente::where('purchase_id', $purchase->id)->exists());
        $this->assertSame('USED', Sealed::where('code', '13272899990201')->value('statut'));
    }

    public function test_un_scelle_non_conforme_n_empeche_pas_non_plus_le_depot_vente(): void
    {
        $purchase = $this->deposer('99272899990202');

        $this->assertTrue(Depotvente::where('purchase_id', $purchase->id)->exists());
        $this->assertFalse(Sealed::where('code', '99272899990202')->exists());
    }
}
