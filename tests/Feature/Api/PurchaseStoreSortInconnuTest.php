<?php

namespace Tests\Feature\Api;

use App\Jobs\SendSmsJob;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\PaiementFailed;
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
 *  UN DÉPÔT SANS RÉPONSE N'EST PAS UN ÉCHEC
 * ============================================================================
 *
 * Quand Push ne répond pas (délai dépassé, 5xx) et que la relecture de l'état
 * ne tranche pas, l'achat NE DOIT PAS devenir relançable : le producteur a
 * peut-être été crédité, et une relance le paierait deux fois. La pesée est
 * conservée, la ligne paiement_failed est posée « en vérification », aucun SMS
 * « a echoue » ne part, et c'est push:reconcile-unknown-payments qui tranchera.
 */
class PurchaseStoreSortInconnuTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private FakePush $push;
    private User $delegue;
    private Farmer $farmer;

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
        Year::factory()->create(['speculation_id' => $speculation->id, 'state' => 1, 'price' => 1000]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);
        $this->farmer = Farmer::factory()->create(['phone' => '0500000077', 'agribusiness_id' => $agribusiness->id]);

        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        $this->removeReferencesFileIfCreated();
        parent::tearDown();
    }

    private function payload(): array
    {
        return [
            'id' => 'SYNC-'.uniqid(),
            'phone' => $this->farmer->phone,
            'farmer_id' => $this->farmer->id,
            'speculation_name' => 'Cacao',
            'amount_push' => 10000,
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'type' => 'ACHAT',
            'certifications' => null,
            'weights' => json_encode([['code' => 'SC-'.uniqid(), 'weight' => 10]]),
        ];
    }

    public function test_un_sort_inconnu_garde_la_pesee_et_place_le_paiement_en_verification(): void
    {
        $this->push->shouldBeUnknown = true;

        $this->postJson('/api/v1/purchase/store', $this->payload())
            ->assertStatus(400)
            ->assertJson(['success' => false, 'pending_verification' => true]);

        $purchase = Purchase::query()->where('farmer_id', $this->farmer->id)->first();
        $this->assertNotNull($purchase, 'La pesee a ete perdue.');
        $this->assertSame('IMPAYE', $purchase->status, 'Un sort inconnu ne vaut pas PAYE.');

        $ligne = PaiementFailed::query()->where('user_id', $this->delegue->id)->first();
        $this->assertNotNull($ligne, 'La ligne paiement_failed doit exister pour que la reconciliation la retrouve.');
        $this->assertTrue($ligne->isPendingVerification(), 'La ligne doit etre en verification, pas relancable.');
        $this->assertSame(PaiementFailed::MOTIF_VERIFICATION, $ligne->reason);
        $this->assertSame('IMPAYE', $ligne->status);

        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_un_refus_explicite_reste_un_echec_relancable_avec_sms(): void
    {
        $this->push->shouldFail = true;

        $this->postJson('/api/v1/purchase/store', $this->payload())
            ->assertStatus(400)
            ->assertJson(['success' => false, 'pending_verification' => false]);

        $ligne = PaiementFailed::query()->where('user_id', $this->delegue->id)->first();
        $this->assertNotNull($ligne);
        $this->assertFalse($ligne->isPendingVerification());
        $this->assertSame('Solde insuffisant', $ligne->reason);

        Queue::assertPushed(SendSmsJob::class);
    }

    /** La charge utile d'une synchronisation hors ligne (weights en tableau, pas en JSON). */
    private function payloadHorsLigne(): array
    {
        $payload = $this->payload();
        $payload['weights'] = [['code' => 'SC-'.uniqid(), 'weight' => 10]];
        $payload['created_at'] = '20261016 12:00:00';
        $payload['updated_at'] = '20261016 12:00:00';

        return $payload;
    }

    public function test_un_sort_inconnu_en_synchronisation_place_le_paiement_en_verification(): void
    {
        $this->push->shouldBeUnknown = true;
        $payload = $this->payloadHorsLigne();

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        $purchase = Purchase::query()->where('reference_synchro', $payload['id'])->first();
        $this->assertNotNull($purchase, 'La pesee synchronisee a ete perdue.');
        $this->assertSame('IMPAYE', $purchase->status);

        $ligne = PaiementFailed::query()->where('user_id', $this->delegue->id)->first();
        $this->assertNotNull($ligne);
        $this->assertTrue($ligne->isPendingVerification());
        $this->assertSame(PaiementFailed::MOTIF_VERIFICATION, $ligne->reason);
        $this->assertDatabaseHas('purchase_sms', ['purchase_id' => $purchase->id, 'status' => 'EN ATTENTE']);

        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_un_refus_explicite_en_synchronisation_reste_relancable_avec_sms(): void
    {
        $this->push->shouldFail = true;
        $payload = $this->payloadHorsLigne();

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        $ligne = PaiementFailed::query()->where('user_id', $this->delegue->id)->first();
        $this->assertNotNull($ligne);
        $this->assertFalse($ligne->isPendingVerification());
        $this->assertSame('Solde insuffisant', $ligne->reason);

        Queue::assertPushed(SendSmsJob::class);
    }
}
