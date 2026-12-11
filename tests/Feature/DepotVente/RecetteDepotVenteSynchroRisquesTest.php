<?php

namespace Tests\Feature\DepotVente;

use App\Models\Agribusiness;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\SealedFormatAuthorization;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Push\PushPaymentSwitch;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Recette QA (commit 806a2e2b + correctifs appsec) : synchro du dépôt-vente
 * fait hors réseau, POST /api/v1/depotvente/store. Complète
 * DepotVenteSynchroHorsReseauTest sur les risques de perte : renvoi après
 * 422 / 500, panne au milieu de l'écriture, doublon concurrent, renvoi d'un
 * dépôt déjà enregistré, id ambigu, dates du terminal, interrupteur Push.
 *
 * Rappel terminal : 200 ou 429 => dépôt local EFFACÉ ; autre code => gardé.
 */
class RecetteDepotVenteSynchroRisquesTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private User $delegue;
    private Farmer $farmer;
    private Year $campagne;
    private object $redis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();
        Bus::fake();
        Mail::fake();
        config(['sealeds.campaign_codes' => ['2324', '2425', '2526', '2627', '2728']]);
        Carbon::setTestNow(Carbon::now()->startOfMinute());

        // Redis en mémoire, SETNX compris (pose atomique de la clé anti-doublon).
        $this->redis = new class {
            public array $store = [];
            public function exists($key) { return isset($this->store[$key]) ? 1 : 0; }
            public function setnx($key, $value) { if (isset($this->store[$key])) { return 0; } $this->store[$key] = $value; return 1; }
            public function set($key, $value, ...$rest) { $this->store[$key] = $value; return true; }
            public function get($key) { return $this->store[$key] ?? null; }
            public function del($key) { unset($this->store[$key]); return 1; }
        };
        Redis::swap($this->redis);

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

        $this->campagne = $this->campagneActive('Cacao');

        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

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

    /** Date du terminal récente (dans la fenêtre acceptée), au format donné. */
    private function ilYa(int $jours, string $format = 'Ymd H:i:s'): string
    {
        return Carbon::now()->subDays($jours)->setTime(8, 5, 0)->format($format);
    }

    private function payload(array $overrides = []): array
    {
        $date = $this->ilYa(2);

        return array_merge([
            'id' => (string) Str::uuid(),
            'farmer_id' => $this->farmer->id,
            'phone' => $this->farmer->phone,
            'speculation_name' => 'Cacao',
            'origin' => 'OFFLINE',
            'type' => 'DEPOT_VENTE',
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'created_at' => $date,
            'updated_at' => $date,
            'weights' => json_encode([['code' => $this->codeScelle(), 'weight' => 62]]),
        ], $overrides);
    }

    private function cle(array $payload): string
    {
        return 'depotvente_request:' . $payload['id'];
    }

    private function dateEnregistree(array $payload, string $colonne = 'created_at'): string
    {
        $brut = (string) Purchase::where('reference_synchro', $payload['id'])->firstOrFail()->getRawOriginal($colonne);

        return substr($brut, 0, 16);
    }

    private function attendue(int $jours): string
    {
        return Carbon::now()->subDays($jours)->setTime(8, 5, 0)->format('Y-m-d H:i');
    }

    // ------------------------------------------------------------------
    //  Renvois après échec
    // ------------------------------------------------------------------

    public function test_renvoi_apres_422_format_de_scelle_passe_une_fois_autorise(): void
    {
        $payload = $this->payload(['weights' => json_encode([['code' => '25010000001', 'weight' => 62]])]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(422);
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());

        // Renvoi identique encore refusé : 422, jamais 429.
        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(422);

        SealedFormatAuthorization::create(['format' => 'order_year_country_sequence', 'agribusiness_id' => $this->delegue->agribusiness_id]);
        // En production chaque requête recharge l'utilisateur et ses relations.
        Passport::actingAs($this->delegue = $this->delegue->fresh());

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame('OFFLINE', $purchase->origin);
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
    }

    public function test_renvoi_apres_500_avant_toute_ecriture_est_accepte(): void
    {
        $panne = true;
        Event::listen('eloquent.creating: ' . Purchase::class, function () use (&$panne) {
            if ($panne) {
                throw new \RuntimeException('Base indisponible (simulation QA)');
            }
        });
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(500);
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());

        $panne = false;
        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
        $this->assertSame(1, PurchaseItem::where('purchase_id', $purchase->id)->count());
    }

    public function test_panne_500_apres_ecriture_des_sacs_rien_ne_reste_et_le_renvoi_passe(): void
    {
        // L'en-tête et les sacs sont écrits, puis l'insertion du dépôt-vente plante.
        $panne = true;
        Event::listen('eloquent.creating: ' . Depotvente::class, function () use (&$panne) {
            if ($panne) {
                throw new \RuntimeException('Panne à l\'écriture du dépôt-vente (simulation QA)');
            }
        });
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(500);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists(), 'Tout ou rien : l\'en-tête doit être annulé.');
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store, 'Rien en base : la clé doit être libérée.');

        $panne = false;
        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();
        $this->assertSame(1, PurchaseItem::where('purchase_id', $purchase->id)->count());
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
    }

    public function test_renvoi_apres_422_campagne_inactive_est_accepte_une_campagne_ouverte(): void
    {
        $speculation = Speculation::factory()->create(['speculation_name' => 'QA-' . uniqid()]);
        $payload = $this->payload(['speculation_name' => $speculation->speculation_name]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(422)->assertJson(['success' => false]);
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());

        $year = Year::factory()->forSpeculation($speculation)->current()->create(['code_ccc' => '']);
        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame((string) $year->id, (string) Purchase::where('reference_synchro', $payload['id'])->value('year_id'));
    }

    public function test_speculation_inconnue_422_sans_ecriture_et_cle_liberee(): void
    {
        $payload = $this->payload(['speculation_name' => 'Inconnue-' . uniqid()]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(422)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
    }

    public function test_paiements_push_coupes_400_sans_ecriture_puis_renvoi_accepte(): void
    {
        PushPaymentSwitch::set(false, 'test', $this->delegue);
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(400);
        $this->assertArrayNotHasKey($this->cle($payload), $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());

        PushPaymentSwitch::set(true, 'test', $this->delegue);
        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();
    }

    // ------------------------------------------------------------------
    //  Doublons et id
    // ------------------------------------------------------------------

    public function test_doublon_concurrent_en_cours_recoit_429_et_ne_retire_pas_la_cle(): void
    {
        $payload = $this->payload();
        $this->redis->store[$this->cle($payload)] = 'processed';

        $this->postJson('/api/v1/depotvente/store', $payload)->assertStatus(429);

        $this->assertArrayHasKey($this->cle($payload), $this->redis->store);
        $this->assertFalse(Purchase::where('reference_synchro', $payload['id'])->exists());
    }

    public function test_renvoi_d_un_depot_deja_enregistre_cle_perdue_ne_double_rien(): void
    {
        $payload = $this->payload();
        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();
        $purchase = Purchase::where('reference_synchro', $payload['id'])->firstOrFail();

        // Clé Redis perdue (purge, bascule) : seul le contrôleur protège.
        $this->redis->store = [];
        $renvoi = array_merge($payload, ['created_at' => $this->ilYa(1), 'updated_at' => $this->ilYa(1)]);
        $this->postJson('/api/v1/depotvente/store', $renvoi)->assertOk();

        $this->assertSame(1, Purchase::where('reference_synchro', $payload['id'])->count());
        $this->assertSame(1, PurchaseItem::where('purchase_id', $purchase->id)->count());
        $this->assertSame(1, Depotvente::where('purchase_id', $purchase->id)->count());
        $this->assertSame($this->attendue(2), $this->dateEnregistree($payload), 'La date du 1er envoi ne doit pas être écrasée.');
    }

    public function test_id_dans_l_adresse_different_du_corps_400_sans_ecriture_ni_cle(): void
    {
        $payload = $this->payload();
        $autre = (string) Str::uuid();

        $this->postJson('/api/v1/depotvente/store?id=' . $autre, $payload)->assertStatus(400)->assertJson(['success' => false]);

        $this->assertFalse(Purchase::whereIn('reference_synchro', [$payload['id'], $autre])->exists());
        $this->assertSame([], $this->redis->store);
    }

    public function test_id_identique_dans_l_adresse_et_le_corps_est_accepte(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/depotvente/store?id=' . $payload['id'], $payload)->assertOk();

        $this->assertTrue(Purchase::where('reference_synchro', $payload['id'])->exists());
    }

    // ------------------------------------------------------------------
    //  Origine et dates du terminal
    // ------------------------------------------------------------------

    public function test_origine_offline_en_minuscules_avec_espaces_est_reconnue(): void
    {
        $payload = $this->payload(['origin' => ' offline ']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame('OFFLINE', Purchase::where('reference_synchro', $payload['id'])->value('origin'));
        $this->assertSame($this->attendue(2), $this->dateEnregistree($payload));
    }

    /** @dataProvider formatsAcceptes */
    public function test_les_formats_absolus_du_terminal_sont_repris(string $format): void
    {
        $date = $this->ilYa(3, $format);
        $payload = $this->payload(['created_at' => $date, 'updated_at' => $date]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame($this->attendue(3), $this->dateEnregistree($payload));
    }

    public function formatsAcceptes(): array
    {
        return [
            'Ymd H:i:s (terminal)' => ['Ymd H:i:s'],
            'Ymd H:i' => ['Ymd H:i'],
            'd/m/Y H:i:s' => ['d/m/Y H:i:s'],
            'd/m/Y H:i' => ['d/m/Y H:i'],
            'd-m-Y H:i:s' => ['d-m-Y H:i:s'],
            'Y-m-d H:i:s' => ['Y-m-d H:i:s'],
            'Y-m-d H:i' => ['Y-m-d H:i'],
        ];
    }

    /** @dataProvider datesRemplaceesParMaintenant */
    public function test_les_dates_hors_regle_sont_remplacees_par_maintenant(string $envoyee): void
    {
        $payload = $this->payload(['created_at' => $envoyee, 'updated_at' => $envoyee]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame(Carbon::now()->format('Y-m-d H:i'), $this->dateEnregistree($payload));
    }

    public function datesRemplaceesParMaintenant(): array
    {
        return [
            'relative -2 years' => ['-2 years'],
            'timestamp @0' => ['@0'],
            'yesterday' => ['yesterday'],
            'débordement 32/13' => ['32/13/2026 08:00:00'],
            'illisible' => ['pas une date'],
            'année 2020' => ['01/01/2020 08:00:00'],
        ];
    }

    public function test_une_date_de_plus_de_30_jours_est_remplacee_par_maintenant(): void
    {
        $payload = $this->payload(['created_at' => $this->ilYa(31), 'updated_at' => $this->ilYa(31)]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame(Carbon::now()->format('Y-m-d H:i'), $this->dateEnregistree($payload));
    }

    public function test_une_date_de_29_jours_dans_la_campagne_est_gardee(): void
    {
        // La borne basse est aussi le début de campagne : on ne vérifie que si
        // la campagne active a commencé avant J-29.
        $debut = \App\Support\CampagnePeriode::pour($this->campagne)->debutCampagne();
        if ($debut !== null && Carbon::createFromFormat('Y-m-d', $debut)->startOfDay()->greaterThan(Carbon::now()->subDays(29))) {
            $this->markTestSkipped('Campagne active commencée il y a moins de 29 jours dans setbc_testing.');
        }

        $payload = $this->payload(['created_at' => $this->ilYa(29), 'updated_at' => $this->ilYa(29)]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame($this->attendue(29), $this->dateEnregistree($payload));
    }

    public function test_une_date_anterieure_au_debut_de_campagne_est_remplacee_par_maintenant(): void
    {
        // Campagne dédiée ouverte il y a 5 jours (year_start_at au format Y-m-d,
        // comme en production).
        $speculation = Speculation::factory()->create(['speculation_name' => 'QA-' . uniqid()]);
        $campagne = Year::factory()->forSpeculation($speculation)->current()->create([
            'code_ccc' => '',
            'year_start_at' => Carbon::now()->subDays(5)->format('Y-m-d'),
            'year_end_at' => Carbon::now()->addMonths(6)->format('Y-m-d'),
        ]);
        $debut = \App\Support\CampagnePeriode::pour($campagne)->debutCampagne();
        $this->assertNotNull($debut);
        $avant = Carbon::createFromFormat('Y-m-d', $debut)->subDay()->setTime(8, 5, 0);
        if ($avant->lessThan(Carbon::now()->subDays(30))) {
            $this->markTestSkipped('Début de campagne hors de la fenêtre de 30 jours : cas non discriminant.');
        }

        $payload = $this->payload([
            'speculation_name' => $speculation->speculation_name,
            'created_at' => $avant->format('Ymd H:i:s'),
            'updated_at' => $avant->format('Ymd H:i:s'),
        ]);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame(Carbon::now()->format('Y-m-d H:i'), $this->dateEnregistree($payload));
    }

    public function test_offline_sans_date_prend_maintenant(): void
    {
        $payload = $this->payload();
        unset($payload['created_at'], $payload['updated_at']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame(Carbon::now()->format('Y-m-d H:i'), $this->dateEnregistree($payload));
    }

    public function test_offline_sans_updated_at_reprend_created_at(): void
    {
        $payload = $this->payload();
        unset($payload['updated_at']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame($this->attendue(2), $this->dateEnregistree($payload, 'updated_at'));
    }

    public function test_en_ligne_la_date_envoyee_par_le_terminal_est_ignoree(): void
    {
        $payload = $this->payload(['origin' => 'ONLINE']);

        $this->postJson('/api/v1/depotvente/store', $payload)->assertOk();

        $this->assertSame('ONLINE', Purchase::where('reference_synchro', $payload['id'])->value('origin'));
        $this->assertSame(Carbon::now()->format('Y-m-d H:i'), $this->dateEnregistree($payload));
    }
}
