<?php

namespace Tests\Feature\Api;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\Support\FakePush;
use Tests\Support\NeedsPurchaseReferencesFile;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  PAR QUEL CANAL L'ACHAT A-T-IL ÉTÉ PAYÉ ?
 * ============================================================================
 *
 * Le mobile nomme le canal dans « gateway ». Une seule valeur est nommée :
 * « MOBILE MONEY ». Un achat direct n'envoie rien. store() en garde trace :
 *
 *   purchases.gateway            -> « MOBILE MONEY » ou NULL (direct)
 *   purchases.mobile_money_phone -> la DESTINATION, figée au moment de l'achat
 *
 * ----------------------------------------------------------------------------
 *  LE POINT DE SÉCURITÉ QUE CES TESTS PROTÈGENT
 * ----------------------------------------------------------------------------
 *
 * La destination d'un achat Mobile Money est le numéro ACTIF de la fiche — celui
 * confirmé par un code SMS envoyé au producteur. Le mobile transmet bien un
 * numéro destinataire (receiver_reference), mais store() ne lui fait pas
 * confiance : il exige que ce numéro CORRESPONDE au numéro actif, et refuse sinon.
 * Sans ce contrôle, un délégué glisserait le sien à l'achat, et l'argent partirait
 * chez lui — la mécanique OTP ne servirait plus à rien.
 *
 * C'est test_un_achat_mobile_money_dont_le_receiver_ne_correspond_pas_est_refuse()
 * qui le tient.
 *
 * (Le montage — Panelys, SMS, Redis, observateurs — reprend celui de
 * PurchaseStoreCharacterizationTest, où chaque neutralisation est expliquée.)
 */
class PurchaseGatewayTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private FakePush $push;
    private User $delegue;
    private Farmer $farmer;
    private Year $year;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReferencesFileIfMissing();
        $this->neutralizeShutdownObservers();

        Queue::fake();

        Redis::shouldReceive('exists')->andReturn(0);
        Redis::shouldReceive('set')->andReturn(true);
        Redis::shouldReceive('get')->andReturn(null);

        $this->withoutMiddleware(\App\Http\Middleware\PreventSameRequestSync::class);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 1,
            'price' => 1000,
        ]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);

        $this->farmer = Farmer::factory()->create([
            'phone' => '0500000000',
            'agribusiness_id' => $agribusiness->id,
        ]);

        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        $this->removeReferencesFileIfCreated();

        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'SYNC-' . uniqid(),
            'phone' => $this->farmer->phone,
            'farmer_id' => $this->farmer->id,
            'speculation_name' => 'Cacao',
            'amount_push' => 10000,
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'type' => 'ACHAT',
            'certifications' => null,
            'weights' => json_encode([
                ['code' => 'SC-' . uniqid(), 'weight' => 10],
            ]),
        ], $overrides);
    }

    private function lastPurchase(): ?Purchase
    {
        return Purchase::query()->where('farmer_id', $this->farmer->id)->first();
    }

    /** Donne au producteur un numéro Mobile Money ACTIF (déjà confirmé par OTP). */
    private function withActiveMobileMoney(string $phone = '0700000001'): void
    {
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $this->farmer->id,
            'phone' => $phone,
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
            'created_by' => $this->delegue->id,
        ]);
    }

    // ------------------------------------------------------------------------
    // LE CANAL DIRECT (PAR DÉFAUT)
    // ------------------------------------------------------------------------

    /** Sans gateway, l'achat est direct : la colonne reste NULL, aucun numéro figé. */
    public function test_sans_gateway_l_achat_est_direct(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertNull($purchase->gateway);
        $this->assertNull($purchase->mobile_money_phone);
        $this->assertFalse($purchase->isMobileMoney());
    }

    /**
     * Une valeur de gateway autre que « MOBILE MONEY » est traitée comme un achat
     * direct : on ne devine pas un canal Mobile Money à partir d'un libellé inconnu.
     */
    public function test_un_gateway_inconnu_est_traite_comme_direct(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => 'ESPECES',
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertNull($purchase->gateway);
        $this->assertNull($purchase->mobile_money_phone);
    }

    // ------------------------------------------------------------------------
    // LE PAIEMENT MOBILE MONEY
    // ------------------------------------------------------------------------

    /** Numéro actif + receiver correspondant : l'achat fige le numéro confirmé. */
    public function test_un_achat_mobile_money_fige_le_numero_actif(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertSame(Purchase::GATEWAY_MOBILE_MONEY, $purchase->gateway);
        $this->assertSame('0700000001', $purchase->mobile_money_phone);
        $this->assertTrue($purchase->isMobileMoney());
    }

    /**
     * Un règlement Mobile Money enregistre ses deux montants sur l'achat, et
     * complète le numéro actif avec ses infos de routage (préfixe pays, point de
     * vente). Rien n'est encore VERSÉ — on ne fait qu'enregistrer.
     */
    public function test_un_achat_mobile_money_enregistre_les_montants_et_le_routage(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'receiver_prefix' => '225',
            'pos_id' => '1143',
            'deposit_amount' => 6300,
            'payout_amount' => 63000,
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertEquals(6300, $purchase->deposit_amount);
        $this->assertEquals(63000, $purchase->payout_amount);

        $number = $this->farmer->activeMobileMoneyNumber()->first();
        $this->assertSame('225', $number->receiver_prefix);
        $this->assertSame('1143', $number->pos_id);
    }

    /** Un achat direct ne porte aucun montant Mobile Money : les colonnes restent NULL. */
    public function test_un_achat_direct_ne_porte_aucun_montant_mobile_money(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'deposit_amount' => 6300,
            'payout_amount' => 63000,
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertNull($purchase->deposit_amount);
        $this->assertNull($purchase->payout_amount);
    }

    /**
     * ⚠️ LE COMPORTEMENT ARGENT : un achat Mobile Money NE TRANSFÈRE RIEN sur le
     * compte push, même quand amount_push est renseigné. On ne fait qu'enregistrer,
     * en attendant l'API de versement Mobile Money. L'achat est tout de même validé
     * (PAYE), à la demande.
     */
    public function test_un_achat_mobile_money_ne_transfere_rien_sur_le_push(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'amount_push' => 10000, // renseigné, mais ne doit PAS partir sur le push
        ]))->assertOk();

        $this->assertCount(0, $this->push->transfers, "Aucun transfert push ne doit avoir lieu pour un achat Mobile Money.");
        $this->assertSame('PAYE', $this->lastPurchase()->status);
    }

    /** Un achat direct avec un montant push, lui, déclenche bien le transfert push. */
    public function test_un_achat_direct_transfere_sur_le_push(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'amount_push' => 10000,
        ]))->assertOk();

        $this->assertCount(1, $this->push->transfers);
        $this->assertSame(10000, $this->push->transfers[0]['amount']);
    }

    /**
     * ⚠️ LE TEST QUI PROTÈGE TOUT LE DISPOSITIF.
     *
     * Le mobile a beau envoyer un numéro destinataire différent du numéro actif
     * confirmé, store() refuse l'achat. Si ce test tombe parce que quelqu'un a
     * « fait confiance au numéro du mobile », c'est la faille que l'OTP ferme qui
     * vient de se rouvrir.
     */
    public function test_un_achat_mobile_money_dont_le_receiver_ne_correspond_pas_est_refuse(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            // Le numéro du délégué, glissé dans la requête : il ne correspond pas.
            'receiver_reference' => '0799999999',
        ]))->assertStatus(400)->assertJson(['success' => false]);

        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }

    /**
     * La destination figée est celle de la FICHE, jamais un numéro brut de la
     * requête : même si le mobile glisse un « mobile_money_phone », c'est le numéro
     * actif confirmé qui est enregistré.
     */
    public function test_la_destination_vient_de_la_fiche_et_jamais_de_la_requete(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'mobile_money_phone' => '0799999999', // doit être ignoré
        ]))->assertOk();

        $this->assertSame('0700000001', $this->lastPurchase()->mobile_money_phone);
    }

    /**
     * Le receiver peut arriver avec le préfixe pays : « 2250700000001 » désigne le
     * même compte que « 0700000001 » et doit donc être accepté.
     */
    public function test_un_receiver_avec_prefixe_pays_correspond(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '2250700000001',
        ]))->assertOk();

        $this->assertSame('0700000001', $this->lastPurchase()->mobile_money_phone);
    }

    /**
     * Sans numéro actif, un paiement Mobile Money n'a aucune destination confirmée :
     * on refuse, et AUCUN achat n'est créé — le garde est placé avant l'écriture.
     */
    public function test_un_achat_mobile_money_sans_numero_actif_est_refuse(): void
    {
        $this->assertNull($this->farmer->activeMobileMoneyNumber);

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertStatus(400)->assertJson(['success' => false]);

        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }
}
