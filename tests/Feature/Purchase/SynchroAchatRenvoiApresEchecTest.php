<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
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
 * Synchronisation d'un achat hors réseau (POST /api/v1/purchase/sms/store,
 * middleware PreventSameRequestSync).
 *
 * Le délégué a déjà été débité par SMS. Côté terminal : 200 ou 429 => l'achat
 * local est EFFACÉ ; toute autre erreur => il est gardé pour un renvoi.
 * - un producteur introuvable doit donner un 4xx (il renvoyait 200) ;
 * - un premier envoi raté ne doit pas transformer les renvois en 429 ;
 * - un vrai doublon reste 429 ;
 * - la clé n'est jamais retirée quand elle préexistait, ni quand l'achat est
 *   déjà en base avec ses sacs (garde-fou argent).
 */
class SynchroAchatRenvoiApresEchecTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private User $delegue;
    private Farmer $farmer;
    private Year $year;
    private object $redis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReferencesFileIfMissing();
        $this->neutralizeShutdownObservers();
        Queue::fake();
        Mail::fake();

        $this->redis = new class {
            public array $store = [];
            public function exists($key) { return isset($this->store[$key]) ? 1 : 0; }
            public function set($key, $value, ...$rest) { $this->store[$key] = $value; return true; }
            public function setnx($key, $value) { if (isset($this->store[$key])) { return 0; } $this->store[$key] = $value; return 1; }
            public function get($key) { return $this->store[$key] ?? null; }
            public function del($key) { unset($this->store[$key]); return 1; }
        };
        Redis::swap($this->redis);

        $this->app->instance('push', new FakePush());

        $speculation = Speculation::where('speculation_name', 'Cacao')->first()
            ?? Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first()
            ?? Year::factory()->forSpeculation($speculation)->current()->create(['price' => 1000, 'code_ccc' => '']);

        // manager / departement / code_ccc : NOT NULL sur le schéma actuel de
        // setbc_testing, absents des factories.
        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001', 'manager' => 'Gérant test', 'departement' => 'Test']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);
        $this->farmer = Farmer::factory()->create([
            'phone' => '05' . random_int(10000000, 99999999),
            'agribusiness_id' => $agribusiness->id,
        ]);

        Passport::actingAs($this->delegue);

        // Paiements Push coupés : storeFromSms enregistre l'achat (IMPAYE) sans
        // écrire date_paiement au format SQL Server « Ymd H:0:0 », que MySQL
        // refuse. Ce test vise le garde anti-doublon, pas le paiement.
        \App\Services\Push\PushPaymentSwitch::set(false, 'test', $this->delegue);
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
            'created_at' => '20261016 12:00:00',
            'updated_at' => '20261016 12:00:00',
            'weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]],
        ], $overrides);
    }

    private function clesHash(): array
    {
        return array_values(array_filter(array_keys($this->redis->store), fn ($k) => str_starts_with($k, 'hash:')));
    }

    public function test_un_producteur_introuvable_renvoie_404_et_libere_la_cle(): void
    {
        $payload = $this->payload(['farmer_id' => 'INCONNU-' . uniqid(), 'phone' => '0000000001']);

        $this->postJson('/api/v1/purchase/sms/store', $payload)
            ->assertStatus(404)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertSame([], $this->clesHash());
    }

    public function test_un_renvoi_apres_un_premier_echec_est_accepte(): void
    {
        $telephone = '07' . random_int(10000000, 99999999);
        $payload = $this->payload(['farmer_id' => 'INCONNU-' . uniqid(), 'phone' => $telephone]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertStatus(404);

        // Le producteur est arrivé entre-temps : le même envoi passe (et non 429).
        $this->farmer->update(['phone' => $telephone]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)
            ->assertOk()->assertJson(['success' => true]);

        $this->assertTrue(Purchase::where('reference_synchro', $payload['id'])->whereHas('purchaseItems')->exists());
    }

    public function test_un_vrai_doublon_reste_refuse_en_429(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();
        $this->assertCount(1, $this->clesHash());

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertStatus(429);
        $this->assertCount(1, $this->clesHash());
    }

    public function test_une_cle_preexistante_n_est_jamais_retiree_meme_si_le_renvoi_echoue(): void
    {
        // Achat abandonné (en-tête sans sacs, > 7 min) : le middleware laisse
        // passer le renvoi alors que la clé existe déjà.
        $payload = $this->payload(['weights' => [['code' => '25010000001', 'weight' => 10]]]);
        $purchase = Purchase::factory()->create([
            'reference_synchro' => $payload['id'],
            'user_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'year_id' => $this->year->id,
            'amount_push' => 0,
        ]);
        DB::table('purchases')->where('id', $purchase->id)->update(['created_at' => Carbon::now()->subMinutes(30)]);

        $middleware = new \App\Http\Middleware\PreventSameRequestSync();
        $cle = 'hash:' . $middleware->generateCrc32Hash(\Illuminate\Http\Request::create('/', 'POST', $payload)->setUserResolver(fn () => $this->delegue));
        $this->redis->store[$cle] = 'processed';

        // Format de scellé non autorisé : 422.
        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertStatus(422);

        $this->assertArrayHasKey($cle, $this->redis->store);
    }

    public function test_la_cle_est_gardee_si_l_achat_est_deja_en_base_avec_ses_sacs(): void
    {
        $payload = $this->payload(['weights' => [['code' => '25010000001', 'weight' => 10]]]);
        $purchase = Purchase::factory()->create([
            'reference_synchro' => $payload['id'],
            'user_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'year_id' => $this->year->id,
            'amount_push' => 0,
        ]);
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchase->id,
            'code' => 'SC-' . uniqid(),
            'weight' => 10,
            'amount' => 10000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertStatus(422);

        $this->assertCount(1, $this->clesHash());
    }

    public function test_un_id_different_entre_adresse_et_corps_est_refuse_sans_poser_de_cle(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/sms/store?id=AUTRE-' . uniqid(), $payload)
            ->assertStatus(400)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertSame([], $this->clesHash());
    }

    public function test_une_date_du_terminal_trop_ancienne_est_ramenee_a_maintenant(): void
    {
        $ancienne = Carbon::now()->subDays(40)->format('d/m/Y H:i');
        $payload = $this->payload(['created_at' => $ancienne, 'updated_at' => $ancienne]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(Carbon::now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('created_at'), 0, 10));
    }

    public function test_une_date_du_terminal_recente_est_reprise(): void
    {
        $date = Carbon::now()->subDays(2)->setTime(9, 15);
        $payload = $this->payload(['created_at' => $date->format('d/m/Y H:i'), 'updated_at' => $date->format('d/m/Y H:i')]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame($date->format('Y-m-d H:i'), substr((string) $purchase->getRawOriginal('created_at'), 0, 16));
    }
}
