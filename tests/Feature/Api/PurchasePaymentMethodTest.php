<?php

namespace Tests\Feature\Api;

use App\Models\Agribusiness;
use App\Models\Farmer;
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
 *  PAR QUEL CANAL LE PRODUCTEUR VEUT-IL ÊTRE PAYÉ ?
 * ============================================================================
 *
 * Au moment de l'achat, le délégué demande au producteur où il veut son argent :
 * sur sa carte PUSH, ou sur son compte Mobile Money. Le mobile transmet ce choix
 * dans « payment_method », et store() doit en garder trace :
 *
 *   purchases.payment_method     -> le CANAL choisi (PUSH ou MOBILE_MONEY)
 *   purchases.mobile_money_phone -> la DESTINATION, figée au moment de l'achat
 *
 * ----------------------------------------------------------------------------
 *  LE POINT DE SÉCURITÉ QUE CES TESTS PROTÈGENT
 * ----------------------------------------------------------------------------
 *
 * Le numéro Mobile Money est lu sur la FICHE du producteur, jamais dans la
 * requête. Sur la fiche, il n'a pu arriver qu'après confirmation par un code SMS
 * envoyé au producteur lui-même. Si store() acceptait un numéro transmis par le
 * mobile, un délégué pourrait glisser le sien au moment de l'achat — et toute la
 * mécanique OTP ne servirait plus à rien.
 *
 * C'est test_le_numero_vient_de_la_fiche_et_jamais_de_la_requete() qui le tient.
 *
 * (Le montage — Panelys, SMS, Redis, observateurs — reprend celui de
 * PurchaseStoreCharacterizationTest, où chaque neutralisation est expliquée.)
 */
class PurchasePaymentMethodTest extends TestCase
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

    /** Donne au producteur un numéro Mobile Money déjà confirmé (2ᵉ cas du parcours). */
    private function withConfirmedMobileMoney(string $phone = '0700000001'): void
    {
        $this->farmer->phone_mobile_money = $phone;
        $this->farmer->save();
    }

    // ------------------------------------------------------------------------
    // LE CANAL PAR DÉFAUT
    // ------------------------------------------------------------------------

    /**
     * Une version du mobile qui ignore encore « payment_method » continue de
     * fonctionner, et l'achat est marqué PUSH.
     *
     * Ce n'est pas une valeur de repli arbitraire : sans ce champ, l'argent part
     * bel et bien sur le compte push. Écrire PUSH dit donc la vérité, là où un
     * NULL laisserait croire « on ne sait pas ».
     */
    public function test_sans_mode_de_paiement_l_achat_est_enregistre_en_push(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertSame(Purchase::PAYMENT_PUSH, $purchase->payment_method);
        $this->assertNull($purchase->mobile_money_phone);
    }

    public function test_un_paiement_push_explicite_ne_retient_aucun_numero(): void
    {
        // Même si le producteur a un numéro confirmé, choisir PUSH n'y touche pas.
        $this->withConfirmedMobileMoney();

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'payment_method' => Purchase::PAYMENT_PUSH,
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertSame(Purchase::PAYMENT_PUSH, $purchase->payment_method);
        $this->assertNull($purchase->mobile_money_phone);
    }

    // ------------------------------------------------------------------------
    // LE PAIEMENT MOBILE MONEY
    // ------------------------------------------------------------------------

    /** 2ᵉ cas du parcours : le numéro est déjà confirmé, l'achat passe sans OTP. */
    public function test_un_paiement_mobile_money_fige_le_numero_du_producteur(): void
    {
        $this->withConfirmedMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'payment_method' => Purchase::PAYMENT_MOBILE_MONEY,
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertSame(Purchase::PAYMENT_MOBILE_MONEY, $purchase->payment_method);
        $this->assertSame('0700000001', $purchase->mobile_money_phone);
    }

    /**
     * ⚠️ LE TEST QUI PROTÈGE TOUT LE DISPOSITIF.
     *
     * Le mobile a beau envoyer un numéro, store() ne le regarde pas : il prend
     * celui de la fiche, le seul qui ait été confirmé par SMS. Si ce test tombe
     * parce que quelqu'un a « ajouté la prise en compte du numéro envoyé », c'est
     * la faille que l'OTP ferme qui vient de se rouvrir.
     */
    public function test_le_numero_vient_de_la_fiche_et_jamais_de_la_requete(): void
    {
        $this->withConfirmedMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'payment_method' => Purchase::PAYMENT_MOBILE_MONEY,
            // Le numéro du délégué, glissé dans la requête : il doit être ignoré.
            'mobile_money_phone' => '0799999999',
        ]))->assertOk();

        $this->assertSame('0700000001', $this->lastPurchase()->mobile_money_phone);
    }

    /**
     * Sans numéro confirmé, un paiement Mobile Money n'a aucune destination : on
     * refuse, et AUCUN achat n'est créé — le garde est placé avant l'écriture.
     */
    public function test_un_paiement_mobile_money_sans_numero_confirme_est_refuse(): void
    {
        $this->assertNull($this->farmer->phone_mobile_money);

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'payment_method' => Purchase::PAYMENT_MOBILE_MONEY,
        ]))->assertStatus(400)->assertJson(['success' => false]);

        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }

    /** Une valeur inconnue est refusée : on n'écrit pas n'importe quoi en base. */
    public function test_un_mode_de_paiement_inconnu_est_refuse(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'payment_method' => 'ESPECES',
        ]))->assertStatus(400)->assertJson(['success' => false]);

        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }
}
