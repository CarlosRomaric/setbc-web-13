<?php

namespace Tests\Feature\Purchase;

use App\Jobs\ProcessPurchaseVerification;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Chargement\DecorDepuisAchats;
use Tests\TestCase;

/**
 * Vérification des sacs par le magasinier, réécrite par lots le 12/12/2026.
 *
 * Fixe ce que l'ancienne version (une passe de ~8 requêtes par sac) laissait
 * en base : une vérification par achat, une ligne par code, le statut reçu
 * (CORRECT par défaut), la ligne d'achat la plus récente du code, les codes
 * inconnus ignorés. Et la coupure de l'API (config chargement).
 */
class VerificationAchatEnLotTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();
        Request::setTrustedHosts([]);
        $this->monterLeDecor();
    }

    private function verifier(array $items): void
    {
        (new ProcessPurchaseVerification([
            'user_id' => (string) $this->gestionnaire->id,
            'items' => array_map(fn ($item) => array_merge([
                'storage_id' => (string) $this->magasin->id,
            ], is_array($item) ? $item : ['code' => $item]), $items),
        ]))->handle();
    }

    private function lignes(string $purchaseId)
    {
        $verification = VerifiedPurchase::where('purchase_id', $purchaseId)->firstOrFail();

        return VerifiedPurchaseItem::where('verified_purchase_id', $verification->id)->get()->keyBy('code');
    }

    public function test_cree_une_ligne_par_sac_avec_sa_ligne_d_achat(): void
    {
        $achat = $this->acheter($this->delegueA, ['0724000000301' => 60, '0724000000302' => 61]);

        $this->verifier(['0724000000301', ['code' => '0724000000302', 'status' => 'MANQUANT']]);

        $lignes = $this->lignes($achat->id);
        $this->assertCount(2, $lignes);
        $this->assertSame('CORRECT', $lignes['0724000000301']->status);
        $this->assertSame('MANQUANT', $lignes['0724000000302']->status);
        $this->assertSame(
            (string) $achat->purchaseItems()->where('code', '0724000000302')->value('id'),
            (string) $lignes['0724000000302']->purchase_item_id
        );
    }

    public function test_revérifier_met_a_jour_sans_doublon(): void
    {
        $achat = $this->acheter($this->delegueA, ['0724000000401' => 60, '0724000000402' => 60]);

        $this->verifier(['0724000000401', '0724000000402']);
        $this->verifier([['code' => '0724000000401', 'status' => 'ABIME'], '0724000000402', '0724000000402']);

        $this->assertSame(1, VerifiedPurchase::where('purchase_id', $achat->id)->count());
        $lignes = $this->lignes($achat->id);
        $this->assertCount(2, $lignes);
        $this->assertSame('ABIME', $lignes['0724000000401']->status);
        $this->assertSame('CORRECT', $lignes['0724000000402']->status);
    }

    public function test_un_code_recu_deux_fois_garde_le_dernier_statut(): void
    {
        $achat = $this->acheter($this->delegueA, ['0724000000501' => 60]);

        $this->verifier([['code' => '0724000000501', 'status' => 'ABIME'], ['code' => '0724000000501', 'status' => 'CORRECT']]);

        $lignes = $this->lignes($achat->id);
        $this->assertCount(1, $lignes);
        $this->assertSame('CORRECT', $lignes['0724000000501']->status);
    }

    public function test_plusieurs_achats_et_codes_inconnus(): void
    {
        $a = $this->acheter($this->delegueA, ['0724000000601' => 60]);
        $b = $this->acheter($this->delegueA, ['0724000000602' => 60, '0724000000603' => 60]);

        $this->verifier(['0724000000601', '0724000000699', '0724000000602', '0724000000603']);

        $this->assertCount(1, $this->lignes($a->id));
        $this->assertCount(2, $this->lignes($b->id));
        $this->assertSame(0, VerifiedPurchaseItem::where('code', '0724000000699')->count());
    }

    public function test_un_gros_chargement_passe_les_lots_d_insertion(): void
    {
        $n = ProcessPurchaseVerification::LOT_INSERTION + 50;
        $sacs = [];
        for ($i = 0; $i < $n; $i++) {
            $sacs[sprintf('0724001%06d', $i)] = 60;
        }
        $achat = $this->acheter($this->delegueA, $sacs);

        $this->verifier(array_map('strval', array_keys($sacs)));

        $this->assertCount($n, $this->lignes($achat->id));
    }

    public function test_api_coupee_repond_200_sans_mettre_en_file(): void
    {
        Queue::fake();
        config(['chargement.verification_achats_active' => false]);
        Passport::actingAs($this->gestionnaire);

        $this->postJson('/api/v1/purchase/store-verified', [
            'items' => [['code' => '0724000000701', 'storage_id' => (string) $this->magasin->id]],
        ])->assertOk()->assertJson(['success' => true]);

        Queue::assertNothingPushed();
    }

    public function test_api_active_met_en_file(): void
    {
        Queue::fake();
        config(['chargement.verification_achats_active' => true]);
        Passport::actingAs($this->gestionnaire);

        $this->postJson('/api/v1/purchase/store-verified', [
            'items' => [['code' => '0724000000801', 'storage_id' => (string) $this->magasin->id]],
        ])->assertOk();

        Queue::assertPushedOn('purchases', ProcessPurchaseVerification::class);
    }
}
