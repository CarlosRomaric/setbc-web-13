<?php

namespace Tests\Feature\Api;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Farmer\PurchaseFarmerResolver;
use App\Services\PanelysPushClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
 *  PRÉ-ENREGISTRÉ + FICHE CARTE AU MÊME NUMÉRO : L'ACHAT VA À LA CARTE
 * ============================================================================
 *
 * Un producteur pré-enregistré (kyc '-2') peut recevoir sa carte : PUSH crée
 * alors une seconde fiche (kyc '0' ou '1') au même téléphone. Tout achat doit
 * être rattaché à la fiche carte, jamais à la fiche pré-enregistrée — sinon le
 * push part vers un matricule sans carte. Voir PurchaseFarmerResolver.
 *
 * (Le montage reprend celui de PurchaseGatewayTest.)
 */
class PurchasePreRegisteredFarmerTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private FakePush $push;
    private User $delegue;
    private Farmer $preEnregistre;
    private Farmer $carte;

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
        $this->app->instance(PanelysPushClient::class, new FakePanelysPushClient());

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 1,
            'price' => 1000,
        ]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);

        // Coopérative ouverte au Mobile Money (config/interoperabilite.php) : la
        // liste livrée est vide et refuserait les achats Mobile Money de ce fichier.
        config(['interoperabilite.cooperatives_ouvertes' => [$agribusiness->reference]]);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);

        // Telles qu'en prod : la fiche pré-enregistrée porte la coopérative, la
        // fiche carte réinjectée par PUSH n'en a pas.
        $this->preEnregistre = Farmer::factory()->create([
            'phone' => '0500000099',
            'kyc' => '-2',
            'agribusiness_id' => $agribusiness->id,
        ]);
        $this->carte = Farmer::factory()->create([
            'phone' => '0500000099',
            'kyc' => '0',
            'agribusiness_id' => null,
        ]);

        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        $this->removeReferencesFileIfCreated();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------
    // LE RÉSOLVEUR
    // ------------------------------------------------------------------------

    public function test_une_fiche_pre_enregistree_est_remplacee_par_la_fiche_carte(): void
    {
        $this->assertSame((string) $this->carte->id, (string) PurchaseFarmerResolver::resolve($this->preEnregistre)->id);
    }

    public function test_une_fiche_carte_reste_elle_meme(): void
    {
        $this->assertSame((string) $this->carte->id, (string) PurchaseFarmerResolver::resolve($this->carte)->id);
    }

    public function test_un_pre_enregistre_sans_fiche_carte_reste_lui_meme(): void
    {
        $seul = Farmer::factory()->create(['phone' => '0500000098', 'kyc' => '-2']);

        $this->assertSame((string) $seul->id, (string) PurchaseFarmerResolver::resolve($seul)->id);
    }

    /** Une autre fiche pré-enregistrée (ou kyc '-1') au même numéro n'est pas une carte. */
    public function test_seules_les_fiches_kyc_0_ou_1_comptent_comme_carte(): void
    {
        $seul = Farmer::factory()->create(['phone' => '0500000097', 'kyc' => '-2']);
        Farmer::factory()->create(['phone' => '0500000097', 'kyc' => '-2']);
        Farmer::factory()->create(['phone' => '0500000097', 'kyc' => '-1']);

        $this->assertSame((string) $seul->id, (string) PurchaseFarmerResolver::resolve($seul)->id);
    }

    public function test_null_reste_null(): void
    {
        $this->assertNull(PurchaseFarmerResolver::resolve(null));
    }

    // ------------------------------------------------------------------------
    // LA RELATION UN-À-UN (et ce qu'en lit Nova)
    // ------------------------------------------------------------------------

    public function test_la_relation_relie_les_deux_fiches_dans_les_deux_sens(): void
    {
        $this->assertSame((string) $this->preEnregistre->id, (string) $this->carte->preRegistration->id);
        $this->assertSame((string) $this->carte->id, (string) $this->preEnregistre->cardFarmer->id);
    }

    public function test_les_compteurs_nova_distinguent_les_fiches_liees(): void
    {
        $seule = Farmer::factory()->create(['phone' => '0500000096', 'kyc' => '1']);

        $counts = Farmer::query()
            ->whereIn('id', [$this->carte->id, $seule->id, $this->preEnregistre->id])
            ->withCount(['preRegistration', 'cardFarmer'])
            ->get()
            ->keyBy(fn ($f) => (string) $f->id);

        $this->assertSame(1, (int) $counts[(string) $this->carte->id]->pre_registration_count);
        $this->assertSame(0, (int) $counts[(string) $seule->id]->pre_registration_count);
        $this->assertSame(1, (int) $counts[(string) $this->preEnregistre->id]->card_farmer_count);
    }

    public function test_un_telephone_vide_ne_lie_rien(): void
    {
        $carte = Farmer::factory()->create(['phone' => '', 'kyc' => '0']);
        Farmer::factory()->create(['phone' => '', 'kyc' => '-2']);

        $this->assertNull($carte->preRegistration);
    }

    public function test_le_filtre_nova_isole_les_cartes_avec_pre_enregistrement(): void
    {
        $seule = Farmer::factory()->create(['phone' => '0500000095', 'kyc' => '1']);

        $ids = (new \App\Nova\Filters\FarmerPreRegistrationLink)
            ->apply(request(), Farmer::query(), 'carte_avec_pre')
            ->whereIn('id', [$this->carte->id, $seule->id, $this->preEnregistre->id])
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->assertSame([(string) $this->carte->id], $ids);
    }

    /** On ne fusionne ni ne crée : l'achat n'ajoute aucune fiche. */
    public function test_l_achat_ne_cree_ni_ne_modifie_aucune_fiche(): void
    {
        $avant = Farmer::count();
        $carteAvant = $this->carte->fresh()->toArray();
        $preAvant = $this->preEnregistre->fresh()->toArray();

        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $this->assertSame($avant, Farmer::count());
        $this->assertEquals($carteAvant, $this->carte->fresh()->toArray());
        $this->assertEquals($preAvant, $this->preEnregistre->fresh()->toArray());
    }

    // ------------------------------------------------------------------------
    // L'ACHAT DIRECT (purchase/store)
    // ------------------------------------------------------------------------

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'SYNC-' . uniqid(),
            'phone' => $this->preEnregistre->phone,
            'farmer_id' => $this->preEnregistre->id,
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

    public function test_l_achat_direct_est_rattache_a_la_fiche_carte_et_paye_sur_son_matricule(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $this->assertSame(1, Purchase::where('farmer_id', $this->carte->id)->count());
        $this->assertSame(0, Purchase::where('farmer_id', $this->preEnregistre->id)->count());
        $this->assertSame($this->carte->identifier, $this->push->transfers[0]['matricule']);
    }

    /**
     * Le numéro Mobile Money a pu être confirmé sur la fiche pré-enregistrée avant
     * l'arrivée de la carte : il reste utilisable, l'achat va quand même à la carte.
     */
    public function lookupLandsOn(): array
    {
        return [
            'la recherche tombe sur la fiche pré-enregistrée' => ['preEnregistre'],
            'la recherche tombe directement sur la carte' => ['carte'],
        ];
    }

    /** @dataProvider lookupLandsOn */
    public function test_un_numero_mobile_money_confirme_sur_la_fiche_pre_enregistree_reste_valable(string $fiche): void
    {
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $this->preEnregistre->id,
            'phone' => '0700000001',
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
            'created_by' => $this->delegue->id,
        ]);

        // Téléphone inconnu : store() ne trouve la fiche que par son id, ce qui
        // fixe le point de départ (sinon « phone OR id » choisit au hasard).
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'phone' => '0999999999',
            'farmer_id' => $this->{$fiche}->id,
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'deposit_amount' => 10000,
        ]))->assertOk();

        $purchase = Purchase::where('farmer_id', $this->carte->id)->first();
        $this->assertNotNull($purchase);
        $this->assertSame('0700000001', $purchase->mobile_money_phone);
    }

    // ------------------------------------------------------------------------
    // PRODUCTEUR REFUSÉ À LA SYNCHRO (LIMITE) : CRÉÉ À SON ACHAT
    // ------------------------------------------------------------------------

    /** La fiche telle que la synchro l'aurait insérée, retenue au refus. */
    private function ficheRefusee(string $agribusinessId): array
    {
        $id = 'TQ' . strtoupper(substr(uniqid(), -9));

        return [
            'id' => $id,
            'identifier' => $id,
            'numPieceIdentite' => null,
            'lastname' => 'BONY',
            'firstname' => 'KOUADIO',
            'phone' => '0500000077',
            'other_phone' => null,
            'residence' => 'Gouabo',
            'sub_prefecture' => null,
            'birthday' => '1988-05-06',
            'birth_place' => 'Gouabo',
            'departement' => 'Grand-Lahou',
            'delegation' => 'ABIDJAN',
            'agribusiness_id' => $agribusinessId,
            'kyc' => '-2',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function test_un_producteur_refuse_a_la_synchro_est_cree_a_son_achat(): void
    {
        $fiche = $this->ficheRefusee((string) $this->delegue->agribusiness_id);
        app(\App\Services\Farmer\PreEnregistrementsEnAttente::class)->retenir($fiche);

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'farmer_id' => $fiche['id'],
            'phone' => $fiche['phone'],
            'amount_push' => 0,
        ]))->assertOk();

        $farmer = Farmer::find($fiche['id']);
        $this->assertNotNull($farmer);
        $this->assertSame('-2', trim((string) $farmer->kyc));
        $this->assertSame('BONY', $farmer->lastname);
        $this->assertSame(1, Purchase::where('farmer_id', $fiche['id'])->count());
    }

    public function test_une_fiche_retenue_par_une_autre_cooperative_n_est_pas_creee(): void
    {
        $autre = Agribusiness::factory()->create();
        $fiche = $this->ficheRefusee((string) $autre->id);
        app(\App\Services\Farmer\PreEnregistrementsEnAttente::class)->retenir($fiche);

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'farmer_id' => $fiche['id'],
            'phone' => $fiche['phone'],
            'amount_push' => 0,
        ]))->assertStatus(400)->assertJsonFragment(['message' => "Ce producteur n'existe pas."]);

        $this->assertFalse(Farmer::where('id', $fiche['id'])->exists());
    }

    public function test_un_producteur_inconnu_et_jamais_refuse_reste_refuse(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'farmer_id' => 'TQINCONNU01',
            'phone' => '0500000066',
            'amount_push' => 0,
        ]))->assertStatus(400)->assertJsonFragment(['message' => "Ce producteur n'existe pas."]);
    }
}
