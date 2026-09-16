<?php

namespace Tests\Feature\Chargement;

use App\Http\Controllers\API\PurchaseController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sealed;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Chargement d'un sac acheté alors que son scellé n'existait pas en base
 * (constaté en prod le 11/09/2026 : 07242500151507, DIVO, « Scellé
 * introuvable »). L'achat prouve que le scellé existe : il est créé au scan.
 */
class ChargementScelleAbsentTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private User $magasinier;
    private Year $year;
    private User $acheteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();

        // fresh() : sortis de la fabrique, les agribusiness_id sont des objets
        // Uuid, et findByCode les compare en strict (!==) comme en prod, où
        // ils arrivent de la base sous forme de chaînes.
        $coop = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        $this->acheteur = User::factory()->coop($coop)->create()->fresh();
        $this->magasinier = User::factory()->coop($coop)->create()->fresh();
        $this->year = Year::factory()->current()->create();
    }

    private function acheter(string $code, float $poids): Purchase
    {
        $purchase = Purchase::factory()->byUser($this->acheteur)->forYear($this->year)->create();
        PurchaseItem::create(['purchase_id' => $purchase->id, 'code' => $code, 'weight' => $poids, 'amount' => 0]);

        return $purchase;
    }

    private function scanner(string $code)
    {
        $this->actingAs($this->magasinier, 'api');
        $request = Request::create('/api/v1/purchase/' . $code, 'GET');
        $request->setUserResolver(fn () => $this->magasinier);

        return (new PurchaseController())->findByCode($request, $code);
    }

    public function test_un_sac_achete_sans_scelle_en_base_passe_et_le_scelle_est_cree(): void
    {
        $this->acheter('07242599990501', 62);

        $response = $this->scanner('07242599990501');

        $this->assertSame(200, $response->getStatusCode());
        $sealed = Sealed::where('code', '07242599990501')->first();
        $this->assertNotNull($sealed);
        $this->assertSame('USED', $sealed->statut);
        $this->assertNotNull($sealed->auto_created_at);
    }

    public function test_un_demi_sac_present_dans_deux_achats_ne_cree_qu_un_scelle(): void
    {
        $this->acheter('07242599990502', 31);
        $this->acheter('07242599990502', 30);

        $this->assertSame(200, $this->scanner('07242599990502')->getStatusCode());
        $this->assertSame(1, Sealed::where('code', '07242599990502')->count());
    }

    public function test_la_structure_du_code_n_est_pas_exigee_quand_l_achat_existe(): void
    {
        // DR 99 inexistante : refusé à l'achat, mais l'achat existe, donc le
        // scellé physique porte bien ce code.
        $this->acheter('99242599990503', 62);

        $this->assertSame(200, $this->scanner('99242599990503')->getStatusCode());
        $this->assertTrue(Sealed::where('code', '99242599990503')->exists());
    }

    public function test_un_code_d_aucun_achat_reste_refuse_et_rien_n_est_cree(): void
    {
        $response = $this->scanner('07242599990504');

        $this->assertSame(400, $response->getStatusCode());
        $this->assertFalse(Sealed::where('code', '07242599990504')->exists());
    }

    public function test_un_scelle_existant_n_est_pas_modifie(): void
    {
        $this->acheter('07242599990505', 62);
        $existant = Sealed::factory()->unused()->create(['code' => '07242599990505']);

        $this->assertSame(200, $this->scanner('07242599990505')->getStatusCode());
        $this->assertSame(1, Sealed::where('code', '07242599990505')->count());
        $this->assertNull($existant->fresh()->auto_created_at);
    }
}
