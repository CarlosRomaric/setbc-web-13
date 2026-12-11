<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseSms;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Support\FakePush;
use Tests\Support\NeedsPurchaseReferencesFile;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Synchro d'un achat hors réseau (POST /api/v1/purchase/sms/store) : le paiement
 * SMS du terminal est enregistré dans purchase_sms sous l'ID TERMINAL. Le serveur
 * le cherchait sous la référence qu'il venait de générer, ne le trouvait jamais
 * et relançait un virement Push : double débit du délégué.
 *
 * NB : un achat marqué PAYE écrit date_paiement au format SQL Server
 * ('Ymd H:0:0'), refusé par MySQL en local. On vérifie donc l'argent (aucun
 * virement) et les écritures faites AVANT cette mise à jour, pas le statut 200.
 */
class SynchroSmsSansDoubleDebitTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private User $delegue;
    private Farmer $farmer;
    private Year $year;
    private FakePush $push;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReferencesFileIfMissing();
        $this->neutralizeShutdownObservers();
        Queue::fake();
        Mail::fake();

        Redis::swap(new class {
            public array $store = [];
            public function exists($key) { return isset($this->store[$key]) ? 1 : 0; }
            public function setnx($key, $value) { if (isset($this->store[$key])) { return 0; } $this->store[$key] = $value; return 1; }
            public function set($key, $value, ...$rest) { $this->store[$key] = $value; return true; }
            public function get($key) { return $this->store[$key] ?? null; }
            public function del($key) { unset($this->store[$key]); return 1; }
        });

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        $speculation = Speculation::where('speculation_name', 'Cacao')->first()
            ?? Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first()
            ?? Year::factory()->forSpeculation($speculation)->current()->create(['price' => 1000, 'code_ccc' => '']);

        $coop = Agribusiness::factory()->create(['pos_id' => 'POS-001', 'manager' => 'Gérant test', 'departement' => 'Test']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
            'username_panelys' => '2250700000000',
        ]);
        $this->farmer = Farmer::factory()->create([
            'phone' => '05' . random_int(10000000, 99999999),
            'agribusiness_id' => $coop->id,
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
            'id' => (string) Str::uuid(),
            'phone' => $this->farmer->phone,
            'farmer_id' => $this->farmer->id,
            'speculation_name' => 'Cacao',
            'amount_push' => 10000,
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'type' => 'ACHAT',
            'certifications' => null,
            'created_at' => now()->subDay()->format('d/m/Y H:i'),
            'updated_at' => now()->subDay()->format('d/m/Y H:i'),
            'weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]],
        ], $overrides);
    }

    private function paiementSms(string $id, string $status, ?string $referencePanelys): PurchaseSms
    {
        // purchase_id est NULLABLE en production (le SMS arrive avant l'achat),
        // mais NOT NULL dans setbc_testing : on le remplit avec un autre achat,
        // que la synchro doit remplacer par le bon.
        $autreAchat = Purchase::factory()->create([
            'user_id' => $this->delegue->id,
            'amount_push' => 0,
            'farmer_id' => $this->farmer->id,
            'year_id' => $this->year->id,
        ]);

        return PurchaseSms::create([
            'reference' => $id,
            'reference_panelys' => $referencePanelys,
            'purchase_id' => $autreAchat->id,
            'status' => $status,
            'amount_push' => 10000,
            'quantity' => 10,
            'user_id' => $this->delegue->id,
            'year_id' => $this->year->id,
        ]);
    }

    public function test_un_achat_deja_paye_par_sms_ne_repart_pas_en_virement_push(): void
    {
        $payload = $this->payload();
        $sms = $this->paiementSms($payload['id'], 'PAYE', 'PNL-123456');

        $this->postJson('/api/v1/purchase/sms/store', $payload);

        $this->assertCount(0, $this->push->transfers, 'Un achat déjà payé par SMS ne doit pas être reviré par Push.');
        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame($purchase->id, $sms->fresh()->purchase_id);
        $this->assertSame('PNL-123456', $purchase->reference);
    }

    public function test_un_paiement_sms_non_confirme_ne_declenche_aucun_virement(): void
    {
        $payload = $this->payload();
        $sms = $this->paiementSms($payload['id'], 'EN ATTENTE', null);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        $this->assertCount(0, $this->push->transfers);
        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame($purchase->id, $sms->fresh()->purchase_id);
    }

    public function test_sans_paiement_sms_le_virement_push_part_une_seule_fois(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/sms/store', $payload);

        $this->assertCount(1, $this->push->transfers);
    }

    public function test_un_virement_refuse_est_enregistre_sous_l_id_terminal(): void
    {
        $this->push->shouldFail = true;
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        // La relance (PaiementController) relit purchase_sms sous reference_synchro.
        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('IMPAYE', $purchase->status);
        $this->assertTrue(PurchaseSms::where('reference', $payload['id'])->where('purchase_id', $purchase->id)->exists());
    }
}
