<?php

namespace Tests\Feature\Api;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\PanelysPushClient;
use App\Services\Push\PushPaymentSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\Support\FakePanelysPushClient;
use Tests\Support\FakePush;
use Tests\Support\NeedsPurchaseReferencesFile;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  INTERRUPTEUR DES PAIEMENTS PUSH (portail développeur)
 * ============================================================================
 *
 * Coupé :
 *   - achat carte (total ou mixte), achat hors ligne, relance → échouent SANS
 *     appeler Panelys ; les achats sont enregistrés dans paiement_failed ;
 *   - dépôt-vente → refusé, rien dans paiement_failed, et surtout aucune clé
 *     anti-doublon laissée dans Redis (sinon 429 définitif au rétablissement).
 * Un achat tout en espèces n'est pas un paiement Push : il passe.
 */
class PushPaymentSwitchTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private FakePush $push;
    private FakePanelysPushClient $pushClient;
    private User $delegue;
    private Farmer $farmer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReferencesFileIfMissing();
        $this->neutralizeShutdownObservers();
        Queue::fake();

        // Même raison que PurchaseStoreCharacterizationTest : la requête SQL
        // Server de ce middleware ne passe pas sur MariaDB.
        $this->withoutMiddleware(\App\Http\Middleware\PreventSameRequestSync::class);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);
        $this->pushClient = new FakePanelysPushClient();
        $this->app->instance(PanelysPushClient::class, $this->pushClient);

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        Year::factory()->create(['speculation_id' => $speculation->id, 'state' => 1, 'price' => 1000]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);
        $this->farmer = Farmer::factory()->create([
            'phone' => '0500000077',
            'agribusiness_id' => $agribusiness->id,
        ]);

        Cache::forget('feature-switch:push_payments');
        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        Cache::forget('feature-switch:push_payments');
        $this->removeReferencesFileIfCreated();

        parent::tearDown();
    }

    private function couper(): void
    {
        PushPaymentSwitch::set(false, 'test', $this->delegue);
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
            'weights' => json_encode([['code' => 'SC-' . uniqid(), 'weight' => 10]]),
        ], $overrides);
    }

    public function test_sans_bascule_les_paiements_sont_ouverts(): void
    {
        $this->assertTrue(PushPaymentSwitch::isEnabled());
    }

    public function test_achat_carte_coupe_echoue_sans_panelys_et_part_en_paiement_echoue(): void
    {
        $this->couper();
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)
            ->assertStatus(400)
            ->assertJson(['success' => false]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('IMPAYE', $purchase->status);
        $this->assertCount(0, $this->push->transfers, 'Panelys a été appelé malgré la coupure.');

        $echec = PaiementFailed::where('reference', $purchase->reference)->firstOrFail();
        $this->assertSame(PushPaymentSwitch::MESSAGE, $echec->reason);
        $this->assertEquals(10000, $echec->amount);
    }

    public function test_achat_tout_en_especes_passe_meme_coupe(): void
    {
        $this->couper();

        $this->postJson('/api/v1/purchase/store', $this->payload(['amount_push' => 0]))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame('PAYE', Purchase::where('farmer_id', $this->farmer->id)->first()->status);
    }

    public function test_achat_hors_ligne_coupe_part_en_paiement_echoue(): void
    {
        $this->couper();
        $payload = $this->payload([
            'weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]],
            'created_at' => '20261123 09:00:00',
            'updated_at' => '20261123 09:00:00',
        ]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('IMPAYE', $purchase->status);
        $this->assertCount(0, $this->push->transfers);
        $this->assertSame(PushPaymentSwitch::MESSAGE, PaiementFailed::where('user_id', $this->delegue->id)->value('reason'));
    }

    public function test_relance_coupee_refusee_et_paiement_laisse_en_attente(): void
    {
        $purchase = Purchase::forceCreate([
            'reference' => 'P-SWITCH-001', 'farmer_id' => $this->farmer->id, 'user_id' => $this->delegue->id,
            'year_id' => Year::first()->id, 'status' => 'IMPAYE', 'origin' => 'ONLINE', 'type' => 'ACHAT',
            'amount_push' => 10000, 'cash_amount' => 0,
        ]);
        $echec = PaiementFailed::forceCreate([
            'reference' => 'P-SWITCH-001', 'pos_id' => 'POS-001', 'sender' => '2250700000000',
            'receiver' => $this->farmer->phone, 'amount' => 10000, 'type' => 'ONLINE',
            'reason' => 'panne', 'user_id' => $this->delegue->id, 'status' => 'IMPAYE',
        ]);
        $this->couper();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(400);

        $this->assertCount(0, $this->push->transfers);
        $this->assertCount(0, $this->pushClient->calls);
        $this->assertNotNull($echec->fresh(), 'La ligne de paiement en échec doit rester pour la relance future.');
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
    }

    public function test_depot_vente_coupe_refuse_sans_rien_ecrire_ni_poser_de_cle_redis(): void
    {
        $this->couper();
        Redis::shouldReceive('exists')->never();
        Redis::shouldReceive('set')->never();

        $payload = $this->payload(['amount_push' => 0]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(400)->assertJson(['success' => false]);

        $this->assertDatabaseMissing('purchases', ['reference_synchro' => $payload['id']]);
        $this->assertSame(0, PaiementFailed::where('user_id', $this->delegue->id)->count());
    }

    public function test_reglement_de_depot_vente_coupe_refuse_sans_transfert(): void
    {
        $this->couper();

        $composant = new \App\Http\Livewire\DepotVente\PaiementDepotVente();
        $composant->confirmedCardAmount = 10000;
        $composant->confirmedCashAmount = 0;
        $echecsAvant = PaiementFailed::count();

        // save() et denied() s'arrêtent avant tout calcul : la vente n'est
        // même pas lue, d'où l'absence de dépôt-vente ici.
        $composant->save();
        $composant->denied();

        $this->assertCount(0, $this->push->transfers, 'Un dépôt-vente a été réglé malgré la coupure.');
        $this->assertSame($echecsAvant, PaiementFailed::count(), 'Un dépôt-vente refusé ne doit rien écrire dans paiement_failed.');
        $this->assertFalse($composant->awaitingConfirmation);
    }

    private function echecs(int $nombre): array
    {
        $ids = [];
        for ($i = 1; $i <= $nombre; $i++) {
            $ids[] = (string) PaiementFailed::forceCreate([
                'reference' => "P-LIST-00{$i}", 'pos_id' => 'POS-001', 'sender' => '2250700000000',
                'receiver' => $this->farmer->phone, 'amount' => 1000 * $i, 'type' => 'ONLINE',
                'reason' => 'panne', 'user_id' => $this->delegue->id, 'status' => 'IMPAYE',
                'created_at' => now()->subMinutes(10 - $i), 'updated_at' => now()->subMinutes(10 - $i),
            ])->id;
        }

        return $ids;
    }

    public function test_coupe_le_mobile_ne_voit_que_les_2_derniers_paiements_en_attente(): void
    {
        $ids = $this->echecs(6);
        $this->couper();

        $data = $this->getJson('/api/v1/payment-failed')->assertOk()->json('data');

        // Les 2 plus récents, du plus ancien au plus récent ; les 4 autres restent en base.
        $this->assertSame([$ids[4], $ids[5]], array_column($data, 'id'));
        $this->assertSame(6, PaiementFailed::where('user_id', $this->delegue->id)->count());
    }

    public function test_ouvert_le_mobile_ne_voit_aussi_que_les_2_derniers_paiements_en_attente(): void
    {
        $ids = $this->echecs(6);

        $data = $this->getJson('/api/v1/payment-failed')->assertOk()->json('data');

        $this->assertSame([$ids[4], $ids[5]], array_column($data, 'id'));
        $this->assertSame(6, PaiementFailed::where('user_id', $this->delegue->id)->count());
    }

    public function test_reste_de_depot_vente_a_zero_quand_coupe(): void
    {
        $this->couper();

        $this->getJson('/api/v1/depotvente/limite')
            ->assertOk()
            ->assertJson(['depotVentesRestant' => 0, 'pushPaymentsEnabled' => false]);
    }

    public function test_seul_un_developpeur_peut_basculer(): void
    {
        $this->actingAs($this->delegue, 'web')
            ->post(route('developer.push-payments.update'), ['enabled' => 0, 'reason' => 'x'])
            ->assertForbidden();

        $this->assertTrue(PushPaymentSwitch::isEnabled());
    }

    public function test_un_developpeur_coupe_avec_motif_puis_retablit(): void
    {
        $dev = User::factory()->create();
        DB::table('role_user')->insert([
            'role_id' => Role::firstOrCreate(['name' => 'DEVELOPER'])->id,
            'user_id' => $dev->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($dev, 'web')
            ->post(route('developer.push-payments.update'), ['enabled' => 0])
            ->assertSessionHasErrors('reason');
        $this->assertTrue(PushPaymentSwitch::isEnabled());

        $this->actingAs($dev, 'web')
            ->post(route('developer.push-payments.update'), ['enabled' => 0, 'reason' => 'incident Panelys'])
            ->assertRedirect(route('developer.dashboard'));
        $this->assertFalse(PushPaymentSwitch::isEnabled());
        $this->assertSame('incident Panelys', PushPaymentSwitch::state()['reason']);

        $this->actingAs($dev, 'web')
            ->post(route('developer.push-payments.update'), ['enabled' => 1])
            ->assertRedirect(route('developer.dashboard'));
        $this->assertTrue(PushPaymentSwitch::isEnabled());

        $this->actingAs($dev, 'web')->get(route('developer.dashboard'))
            ->assertOk()->assertSee('Paiements Push')->assertSee('ACTIVÉS');
    }
}
