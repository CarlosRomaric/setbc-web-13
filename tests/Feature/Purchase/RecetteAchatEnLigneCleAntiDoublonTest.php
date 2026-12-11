<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\SealedFormatAuthorization;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\Support\FakePush;
use Tests\Support\NeedsPurchaseReferencesFile;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Recette QA (commit 806a2e2b) : achat EN LIGNE POST /api/v1/purchase/store,
 * AVEC le vrai middleware PreventSameRequestSync (non désactivé ici).
 *
 * Le commit retire la clé anti-doublon après un échec « quand rien n'est
 * enregistré ». Le risque est l'argent : une clé retirée à tort laisserait un
 * renvoi relancer un virement Push. On vérifie donc, pour chaque issue du
 * paiement (réussi, refusé, sans réponse, exception, panne après virement), que
 * le renvoi prend 429 et que Push n'a été appelé qu'UNE fois ; et que les échecs
 * survenus AVANT toute écriture laissent bien passer le renvoi.
 */
class RecetteAchatEnLigneCleAntiDoublonTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private User $delegue;
    private Farmer $farmer;
    private FakePush $push;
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
            public function setnx($key, $value) { if (isset($this->store[$key])) { return 0; } $this->store[$key] = $value; return 1; }
            public function set($key, $value, ...$rest) { $this->store[$key] = $value; return true; }
            public function get($key) { return $this->store[$key] ?? null; }
            public function del($key) { unset($this->store[$key]); return 1; }
        };
        Redis::swap($this->redis);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        $this->campagneActive('Cacao');

        // manager / departement : NOT NULL sur le schéma actuel de setbc_testing.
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

    private function campagneActive(string $nom): Year
    {
        $speculation = Speculation::where('speculation_name', $nom)->first()
            ?? Speculation::factory()->create(['speculation_name' => $nom]);

        return Year::where('speculation_id', $speculation->id)->where('state', '1')->first()
            ?? Year::factory()->forSpeculation($speculation)->current()->create(['price' => 1000, 'code_ccc' => '']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'QA-ONLINE-' . uniqid(),
            'phone' => $this->farmer->phone,
            'farmer_id' => $this->farmer->id,
            'speculation_name' => 'Cacao',
            'amount_push' => 10000,
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'type' => 'ACHAT',
            'certifications' => null,
            'weights' => json_encode([['code' => 'SC-' . uniqid(), 'weight' => 10]]),
        ], $overrides);
    }

    private function cle(array $payload): string
    {
        $request = Request::create('/', 'POST', $payload)->setUserResolver(fn () => $this->delegue);
        $this->actingAs($this->delegue, 'api');

        return 'hash:' . (new \App\Http\Middleware\PreventSameRequestSync())->generateCrc32Hash($request);
    }

    private function avecSacs(string $id): bool
    {
        return Purchase::where('reference_synchro', $id)->whereHas('purchaseItems')->exists();
    }

    public function test_achat_paye_puis_renvoi_identique_429_sans_second_virement(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)->assertOk()->assertJson(['success' => true]);
        $this->assertArrayHasKey($this->cle($payload), $this->redis->store);

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
        $this->assertSame(1, Purchase::where('reference_synchro', $payload['id'])->count());
    }

    public function test_paiement_refuse_achat_impaye_cle_gardee_et_renvoi_sans_second_virement(): void
    {
        $this->push->shouldFail = true;
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(400)->assertJson(['success' => false]);
        $this->assertSame('IMPAYE', Purchase::where('reference_synchro', $payload['id'])->value('status'));
        $this->assertArrayHasKey($this->cle($payload), $this->redis->store, 'La clé doit rester : un achat IMPAYE avec sacs est en base.');

        // Push rétabli entre-temps : le renvoi ne doit surtout pas relancer le virement.
        $this->push->shouldFail = false;
        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
    }

    public function test_paiement_sans_reponse_cle_gardee_et_renvoi_sans_second_virement(): void
    {
        $this->push->noResponse = true;
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(400);
        $this->assertArrayHasKey($this->cle($payload), $this->redis->store);

        $this->push->noResponse = false;
        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
    }

    public function test_paiement_en_exception_cle_gardee_et_renvoi_sans_second_virement(): void
    {
        $push = new class extends FakePush {
            public bool $leverException = true;
            public function transferByMatricule($amount, $posId, $senderNumber, $matricule, $reference, $metadata = null): array
            {
                $resultat = parent::transferByMatricule($amount, $posId, $senderNumber, $matricule, $reference, $metadata);
                if ($this->leverException) {
                    throw new \RuntimeException('Délai dépassé (simulation QA)');
                }
                return $resultat;
            }
        };
        $this->push = $push;
        $this->app->instance('push', $push);
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(400);
        $this->assertArrayHasKey($this->cle($payload), $this->redis->store);

        $push->leverException = false;
        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertCount(1, $push->transfers);
    }

    public function test_panne_500_apres_virement_reussi_cle_gardee_et_renvoi_sans_second_virement(): void
    {
        // Le virement part, puis l'enregistrement du statut PAYE plante (base, verrou...).
        $panne = true;
        Event::listen('eloquent.saving: ' . Purchase::class, function (Purchase $purchase) use (&$panne) {
            if ($panne && $purchase->status === 'PAYE') {
                throw new \RuntimeException('Panne après virement (simulation QA)');
            }
        });
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(500);
        $this->assertCount(1, $this->push->transfers);
        $this->assertTrue($this->avecSacs($payload['id']));
        $this->assertArrayHasKey($this->cle($payload), $this->redis->store, 'Argent parti : la clé ne doit jamais être retirée.');

        $panne = false;
        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
    }

    public function test_renvoi_avec_un_autre_id_apres_paiement_reste_429(): void
    {
        $payload = $this->payload();
        $this->postJson('/api/v1/purchase/store', $payload)->assertOk();

        $renvoi = array_merge($payload, ['id' => 'QA-ONLINE-' . uniqid()]);
        $this->postJson('/api/v1/purchase/store', $renvoi)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
        $this->assertFalse(Purchase::where('reference_synchro', $renvoi['id'])->exists());
    }

    public function test_renvoi_apres_422_format_de_scelle_passe_une_fois_autorise_avec_un_seul_virement(): void
    {
        $payload = $this->payload(['weights' => json_encode([['code' => '25010000001', 'weight' => 10]])]);

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(422);
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertCount(0, $this->push->transfers);

        // Renvoi identique, toujours refusé : 422 encore (jamais 429).
        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(422);

        // Format autorisé pour la coopérative : le renvoi passe, un seul virement.
        SealedFormatAuthorization::create(['format' => 'order_year_country_sequence', 'agribusiness_id' => $this->delegue->agribusiness_id]);
        // En production chaque requête recharge l'utilisateur ; ici on lui retire
        // la relation déjà mémorisée par les requêtes précédentes.
        Passport::actingAs($this->delegue = $this->delegue->fresh());
        $this->postJson('/api/v1/purchase/store', $payload)->assertOk()->assertJson(['success' => true]);
        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
    }

    public function test_renvoi_apres_500_avant_toute_ecriture_passe_avec_un_seul_virement(): void
    {
        // Spéculation sans campagne active : store() plante sur $year->id avant d'écrire.
        $speculation = Speculation::factory()->create(['speculation_name' => 'QA-' . uniqid()]);
        $payload = $this->payload(['speculation_name' => $speculation->speculation_name]);

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(500);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
        $this->assertCount(0, $this->push->transfers);

        Year::factory()->forSpeculation($speculation)->current()->create(['price' => 1000, 'code_ccc' => '']);
        $this->postJson('/api/v1/purchase/store', $payload)->assertOk()->assertJson(['success' => true]);

        $this->assertCount(1, $this->push->transfers);
    }

    public function test_doublon_concurrent_en_cours_recoit_429_et_ne_retire_pas_la_cle(): void
    {
        // Une 1re requête identique est en vol : elle a posé la clé, rien en base encore.
        $payload = $this->payload();
        $cle = $this->cle($payload);
        $this->redis->store[$cle] = 'processed';

        $this->postJson('/api/v1/purchase/store', $payload)->assertStatus(429);

        $this->assertArrayHasKey($cle, $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertCount(0, $this->push->transfers);
    }

    public function test_id_dans_l_adresse_different_du_corps_400_sans_ecriture_ni_virement(): void
    {
        $payload = $this->payload();
        $autre = 'QA-ONLINE-' . uniqid();

        $this->postJson('/api/v1/purchase/store?id=' . $autre, $payload)->assertStatus(400)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::whereIn('reference_synchro', [$payload['id'], $autre])->exists());
        $this->assertSame([], $this->redis->store);
        $this->assertCount(0, $this->push->transfers);
    }

    public function test_synchro_sms_id_dans_l_adresse_different_du_corps_400(): void
    {
        $payload = $this->payload(['weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]]]);

        $this->postJson('/api/v1/purchase/sms/store?id=AUTRE-' . uniqid(), $payload)->assertStatus(400);

        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertSame([], $this->redis->store);
        $this->assertCount(0, $this->push->transfers);
    }

    public function test_synchro_sms_garde_une_date_recente_du_terminal_et_remplace_une_date_relative(): void
    {
        // Paiements Push coupés : storeFromSms enregistre l'achat (IMPAYE) sans
        // écrire date_paiement au format SQL Server « Ymd H:0:0 », que MySQL
        // refuse (limite de l'environnement local, voir SynchroAchatRenvoiApresEchecTest).
        \App\Services\Push\PushPaymentSwitch::set(false, 'test', $this->delegue);
        $recente = now()->subDays(2)->setTime(8, 5, 0);
        $payload = $this->payload([
            'created_at' => $recente->format('Ymd H:i:s'),
            'updated_at' => $recente->format('Ymd H:i:s'),
            'weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]],
        ]);
        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk()->assertJson(['success' => true]);
        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('OFFLINE', $purchase->origin);
        $this->assertSame($recente->format('Y-m-d H:i'), substr((string) $purchase->getRawOriginal('created_at'), 0, 16));

        $antidate = $this->payload([
            'created_at' => '-2 years',
            'updated_at' => '-2 years',
            'weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]],
        ]);
        $this->postJson('/api/v1/purchase/sms/store', $antidate)->assertOk();
        $this->assertSame(
            now()->format('Y-m-d'),
            substr((string) Purchase::where('reference_synchro', $antidate['id'])->firstOrFail()->getRawOriginal('created_at'), 0, 10)
        );

        $this->assertCount(0, $this->push->transfers);
    }

    public function test_synchro_sms_virement_refuse_cle_gardee_et_renvoi_sans_second_virement(): void
    {
        // purchase/sms/store appelle Push quand amount_push > 0. Refusé : achat
        // IMPAYE avec ses sacs, la clé doit rester pour qu'aucun renvoi ne revire.
        $this->push->shouldFail = true;
        $payload = $this->payload([
            'created_at' => now()->subDay()->format('Ymd H:i:s'),
            'updated_at' => now()->subDay()->format('Ymd H:i:s'),
            'weights' => [['code' => 'SC-' . uniqid(), 'weight' => 10]],
        ]);

        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertOk();
        $this->assertSame('IMPAYE', Purchase::where('reference_synchro', $payload['id'])->value('status'));
        $this->assertCount(1, $this->push->transfers);
        $this->assertCount(1, array_filter(array_keys($this->redis->store), fn ($k) => str_starts_with($k, 'hash:')));

        $this->push->shouldFail = false;
        $this->postJson('/api/v1/purchase/sms/store', $payload)->assertStatus(429);

        $this->assertCount(1, $this->push->transfers);
    }
}
