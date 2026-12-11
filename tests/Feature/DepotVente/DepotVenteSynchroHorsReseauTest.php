<?php

namespace Tests\Feature\DepotVente;

use App\Models\Agribusiness;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Sealed\SealedUsage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Dépôt-vente fait hors réseau puis synchronisé (POST /api/v1/depotvente/store
 * avec origin = OFFLINE).
 *
 * Côté terminal : 200 ou 429 => l'achat local est EFFACÉ ; toute autre erreur
 * => il est gardé pour un renvoi. D'où les règles verrouillées ici :
 * - l'origine, la spéculation et la date du terminal sont respectées ;
 * - un producteur introuvable donne un 4xx (jamais 200 ni 429) ;
 * - un premier envoi raté ne transforme pas les renvois en 429 ;
 * - un vrai doublon (achat déjà enregistré) reste refusé en 429.
 */
class DepotVenteSynchroHorsReseauTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private User $delegue;
    private Farmer $farmer;
    private object $redis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();
        Bus::fake();
        Mail::fake();
        config(['sealeds.campaign_codes' => ['2324', '2425', '2526', '2627', '2728']]);

        // Redis en mémoire : on veut observer la clé anti-doublon posée / retirée.
        $this->redis = new class {
            public array $store = [];
            public function exists($key) { return isset($this->store[$key]) ? 1 : 0; }
            public function set($key, $value, ...$rest) { $this->store[$key] = $value; return true; }
            public function setnx($key, $value) { if (isset($this->store[$key])) { return 0; } $this->store[$key] = $value; return 1; }
            public function get($key) { return $this->store[$key] ?? null; }
            public function del($key) { unset($this->store[$key]); return 1; }
        };
        Redis::swap($this->redis);

        // manager / departement / code_ccc : NOT NULL sur le schéma actuel de
        // setbc_testing, absents des factories. Fournis ici pour que le test ne
        // dépende pas de l'état du clone de la base.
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

        $this->campagneActive('Cacao');
        $this->campagneActive('Café');

        Passport::actingAs($this->delegue);
    }

    /** store() prend la PREMIÈRE spéculation du nom : on s'assure qu'elle a une campagne active. */
    private function campagneActive(string $nom): Year
    {
        $speculation = Speculation::where('speculation_name', $nom)->first()
            ?? Speculation::factory()->create(['speculation_name' => $nom]);

        return Year::where('speculation_id', $speculation->id)->where('state', '1')->first()
            ?? Year::factory()->forSpeculation($speculation)->current()->create(['code_ccc' => '']);
    }

    private function codeScelle(): string
    {
        return '132728' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'farmer_id' => $this->farmer->id,
            'phone' => $this->farmer->phone,
            'speculation_name' => 'Cacao',
            'origin' => 'OFFLINE',
            'type' => 'DEPOT_VENTE',
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'due_date' => now()->addMonth()->format('Y-m-d'),
            'created_at' => $this->ilYaDeuxJours()->format('Ymd H:i:s'),
            'updated_at' => $this->ilYaDeuxJours()->format('Ymd H:i:s'),
            'weights' => json_encode([['code' => $this->codeScelle(), 'weight' => 62]]),
        ], $overrides);
    }

    /** Une date récente : la date du terminal n'est reprise que sur 30 jours. */
    private function ilYaDeuxJours(): Carbon
    {
        return now()->subDays(2)->setTime(12, 34);
    }

    public function test_un_depot_vente_hors_reseau_est_enregistre_offline_a_la_date_du_terminal(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store', $payload)
            ->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('OFFLINE', $purchase->origin);
        $this->assertSame($this->ilYaDeuxJours()->format('Y-m-d H:i'), substr((string) $purchase->getRawOriginal('created_at'), 0, 16));
        $this->assertTrue(Depotvente::where('purchase_id', $purchase->id)->exists());
    }

    public function test_la_date_du_terminal_au_format_jour_mois_annee_est_reprise(): void
    {
        // Format réel du terminal (DateUtilities.now : dd/MM/yyyy HH:mm).
        $date = now()->subDays(3)->setTime(8, 5);
        $payload = $this->payload(['created_at' => $date->format('d/m/Y H:i'), 'updated_at' => $date->format('d/m/Y H:i')]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame($date->format('Y-m-d H:i'), substr((string) $purchase->getRawOriginal('created_at'), 0, 16));
    }

    public function test_une_date_de_plus_de_30_jours_est_ramenee_a_maintenant(): void
    {
        $ancienne = now()->subDays(40)->format('d/m/Y H:i');
        $payload = $this->payload(['created_at' => $ancienne, 'updated_at' => $ancienne]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('created_at'), 0, 10));
    }

    public function test_une_date_relative_n_est_pas_interpretee(): void
    {
        $payload = $this->payload(['created_at' => '-2 years', 'updated_at' => '@0']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('created_at'), 0, 10));
        $this->assertSame(now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('updated_at'), 0, 10));
    }

    public function test_un_id_different_entre_adresse_et_corps_est_refuse(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store?id=AUTRE-' . uniqid(), $payload)
            ->assertStatus(400)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertArrayNotHasKey('depotvente_request:' . $payload['id'], $this->redis->store);
    }

    public function test_un_echec_en_cours_d_ecriture_ne_laisse_rien_et_le_renvoi_passe(): void
    {
        $payload = $this->payload();

        // Le marquage du scellé plante APRÈS l'écriture de l'en-tête et du sac.
        $this->app->instance(SealedUsage::class, new class {
            public function markUsed($user, string $code, $purchaseItemId = null): void
            {
                throw new \RuntimeException('panne simulée');
            }
        });

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(500);

        // Transaction annulée : ni en-tête, ni sac, ni dépôt-vente ; clé libérée.
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertArrayNotHasKey('depotvente_request:' . $payload['id'], $this->redis->store);

        $this->app->forgetInstance(SealedUsage::class);
        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
    }

    public function test_une_date_illisible_retombe_sur_maintenant(): void
    {
        $payload = $this->payload(['created_at' => 'pas une date', 'updated_at' => 'pas une date']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('created_at'), 0, 10));
    }

    public function test_une_date_dans_le_futur_est_ramenee_a_maintenant(): void
    {
        $futur = now()->addYear()->format('Ymd H:i:s');
        $payload = $this->payload(['created_at' => $futur, 'updated_at' => $futur]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('created_at'), 0, 10));
    }

    public function test_un_depot_vente_en_ligne_reste_online_a_l_heure_du_serveur(): void
    {
        $payload = $this->payload();
        unset($payload['origin']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('ONLINE', $purchase->origin);
        $this->assertSame(now()->format('Y-m-d'), substr((string) $purchase->getRawOriginal('created_at'), 0, 10));
    }

    public function test_une_origine_inconnue_est_ramenee_a_online(): void
    {
        $payload = $this->payload(['origin' => 'PIRATE']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame('ONLINE', Purchase::where('reference_synchro', $payload['id'])->value('origin'));
    }

    public function test_un_depot_vente_de_cafe_n_est_pas_range_en_cacao(): void
    {
        $cafe = Speculation::where('speculation_name', 'Café')->first();
        $payload = $this->payload(['speculation_name' => 'Café']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame($cafe->id, Year::find($purchase->year_id)->speculation_id);
    }

    public function test_sans_speculation_le_depot_vente_reste_en_cacao(): void
    {
        $cacao = Speculation::where('speculation_name', 'Cacao')->first();
        $payload = $this->payload();
        unset($payload['speculation_name']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame($cacao->id, Year::find($purchase->year_id)->speculation_id);
    }

    public function test_un_producteur_introuvable_renvoie_404_sans_rien_enregistrer(): void
    {
        $payload = $this->payload(['farmer_id' => 'INCONNU-' . uniqid(), 'phone' => '0000000000']);

        $this->postJson('/api/v1/depotvente/store', $payload)
            ->assertStatus(404)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
    }

    public function test_un_renvoi_apres_un_premier_echec_est_accepte(): void
    {
        $payload = $this->payload(['farmer_id' => 'INCONNU-' . uniqid(), 'phone' => '0000000000']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(404);
        $this->assertArrayNotHasKey('depotvente_request:' . $payload['id'], $this->redis->store);

        // Le producteur est arrivé entre-temps : le renvoi passe (et non 429).
        $payload['farmer_id'] = $this->farmer->id;
        $this->postJson('/api/v1/depotvente/store', $payload)
            ->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
    }

    public function test_un_vrai_doublon_reste_refuse_en_429(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();
        $this->assertArrayHasKey('depotvente_request:' . $payload['id'], $this->redis->store);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(429);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
    }
}
