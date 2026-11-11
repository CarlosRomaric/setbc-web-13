<?php

namespace Tests\Feature\Api;

use App\Jobs\SendSmsJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  RECETTE QA : LIMITE DE PRÉ-ENREGISTREMENT, PAR DE VRAIES REQUÊTES HTTP
 * ============================================================================
 *
 * FarmerPreRegistrationQuotaTest appelle le contrôleur directement. Ici on
 * passe par le VRAI chemin du mobile : route, middleware auth:api (jeton
 * Passport), contrôleur, réponse JSON. La limite vient de
 * config('cooperatives.prefarmer_limit') ; les places restantes sont
 * limite − pré-enregistrés (kyc '-2') de la coopérative.
 *
 *  Q01 la route GET existe et renvoie le bon format au délégué connecté ;
 *  Q02 lot exactement égal aux places restantes : tout passe, restant à 0 ;
 *  Q03 rejeu du même lot (réseau coupé, le mobile renvoie) : pas de 2e décompte ;
 *  Q04 numéro en double : le producteur écarté ne prend pas de place ;
 *  Q05 producteur invalide : ne prend pas de place ;
 *  Q06 panne base pendant la synchro : rien n'est créé, les places restent ;
 *  Q07 producteur refusé puis limite relevée : renvoyé, il est créé ;
 *  Q08 coopérative au-dessus de la limite : 0 place, rien n'est créé ;
 *  Q09 l'API GET reflète la synchro qui vient d'avoir lieu ;
 *  Q10 un délégué ne peut pas lire le quota d'une autre coopérative (paramètre ignoré).
 *
 * Passport::actingAs($user) remplace le jeton : c'est l'équivalent, en test,
 * d'un mobile connecté avec le compte de ce délégué.
 */
class FarmerPreRegistrationQuotaRecetteTest extends TestCase
{
    use DatabaseTransactions;

    private const SYNC = '/api/v1/farmers-synchronisation';
    private const QUOTA = '/api/v1/farmers/pre-registrations';

    private Agribusiness $coop;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();

        $dr = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $this->coop = Agribusiness::factory()->forDelegation($dr)->create();
        $this->delegue = User::factory()->coop($this->coop)->create(['departement' => 'Grand-Lahou']);
    }

    // ------------------------------------------------------------------
    //  Outils
    // ------------------------------------------------------------------

    /** Fixe la limite pour CE test (config() est remis à zéro entre deux tests). */
    private function limite(int $limite): void
    {
        config(['cooperatives.prefarmer_limit' => $limite]);
    }

    /** Places restantes de la coopérative, calculées comme le contrôleur. */
    private function places(): int
    {
        $total = Farmer::where('agribusiness_id', $this->coop->id)->where('kyc', Farmer::KYC_PRE_ENREGISTRE)->count();

        return max(0, (int) config('cooperatives.prefarmer_limit') - $total);
    }

    /** Numéro réaliste (10 chiffres) que personne n'a en base. */
    private function numeroLibre(): string
    {
        do {
            $numero = '01' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (Farmer::where('phone', $numero)->orWhere('other_phone', $numero)->exists());

        return $numero;
    }

    private function producteur(array $surcharge = []): array
    {
        return array_merge([
            'identifier' => 'QA' . strtoupper(Str::random(9)),
            'lastname' => 'KONAN',
            'firstname' => 'Aïcha Hélène',
            'phone' => $this->numeroLibre(),
            'residence' => 'Méagui',
        ], $surcharge);
    }

    private function synchroniser(array $farmers)
    {
        Passport::actingAs($this->delegue);

        return $this->postJson(self::SYNC, ['farmers' => $farmers]);
    }

    // ------------------------------------------------------------------
    //  Cas de recette
    // ------------------------------------------------------------------

    public function test_q01_la_route_renvoie_le_quota_au_format_attendu(): void
    {
        Farmer::factory()->count(2)->create(['agribusiness_id' => $this->coop->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);
        Passport::actingAs($this->delegue);

        $this->getJson(self::QUOTA)
            ->assertOk()
            ->assertExactJson([
                'status' => 'success',
                'message' => 'Quota de pré-enregistrement de la coopérative',
                'data' => [
                    'agribusiness_id' => trim((string) $this->coop->id),
                    'total_prefarmers' => 2,
                    'limit_prefarmers' => 10,
                    'count_prefarmers' => 8,
                ],
            ]);
    }

    public function test_q02_un_lot_egal_aux_places_restantes_passe_entierement(): void
    {
        $this->limite(3);

        $this->synchroniser([$this->producteur(), $this->producteur(), $this->producteur()])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.created', 3)
            ->assertJsonPath('data.quota_exceeded_count', 0)
            ->assertJsonPath('data.count_prefarmers', 0);

        $this->assertSame(0, $this->places());
    }

    public function test_q03_le_rejeu_du_meme_lot_ne_decompte_pas_deux_fois(): void
    {
        $lot = [$this->producteur(), $this->producteur()];

        $this->synchroniser($lot)->assertJsonPath('data.created', 2);
        $this->synchroniser($lot)
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 2)
            ->assertJsonPath('data.count_prefarmers', 8);

        $this->assertSame(8, $this->places());
    }

    public function test_q04_un_numero_en_double_ne_prend_pas_de_place(): void
    {
        $existant = Farmer::factory()->create(['phone' => $this->numeroLibre()]);

        $this->synchroniser([$this->producteur(['phone' => $existant->phone])])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.duplicates_count', 1);

        $this->assertSame(10, $this->places());
    }

    public function test_q05_un_producteur_invalide_ne_prend_pas_de_place(): void
    {
        $this->synchroniser([$this->producteur(['phone' => '070102030'])]) // 9 chiffres
            ->assertOk()
            ->assertJsonPath('data.invalid_count', 1);

        $this->assertSame(10, $this->places());
    }

    public function test_q06_une_panne_base_ne_prend_aucune_place(): void
    {
        $this->limite(5);
        $producteur = $this->producteur();
        // La panne survient en fin de transaction (écriture de farmer_syncs),
        // APRÈS l'insertion du producteur : le rollback doit l'effacer.
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'farmer_syncs')) {
                throw new \RuntimeException('panne simulée');
            }
        });

        $this->synchroniser([$producteur])->assertStatus(500);

        $this->assertSame(5, $this->places());
        $this->assertFalse(Farmer::where('id', $producteur['identifier'])->exists());
        Bus::assertNotDispatched(SendSmsJob::class);
    }

    public function test_q07_un_producteur_refuse_est_cree_quand_on_releve_la_limite(): void
    {
        $this->limite(0);
        $producteur = $this->producteur();

        $this->synchroniser([$producteur])->assertJsonPath('data.quota_exceeded_count', 1);

        $this->limite(1);
        $this->synchroniser([$producteur])
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.count_prefarmers', 0);

        $this->assertTrue(Farmer::where('id', $producteur['identifier'])->exists());
    }

    public function test_q08_une_cooperative_au_dessus_de_la_limite_a_zero_place(): void
    {
        Farmer::factory()->count(12)->create(['agribusiness_id' => $this->coop->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);

        $this->synchroniser([$this->producteur()])
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.quota_exceeded_count', 1)
            ->assertJsonPath('data.count_prefarmers', 0);

        Passport::actingAs($this->delegue);
        $this->getJson(self::QUOTA)
            ->assertJsonPath('data.total_prefarmers', 12)
            ->assertJsonPath('data.count_prefarmers', 0);
    }

    public function test_q09_l_api_reflete_la_synchro_qui_vient_d_avoir_lieu(): void
    {
        $this->synchroniser([$this->producteur(), $this->producteur(), $this->producteur(), $this->producteur()]);

        Passport::actingAs($this->delegue);
        $this->getJson(self::QUOTA)
            ->assertJsonPath('data.total_prefarmers', 4)
            ->assertJsonPath('data.count_prefarmers', 6);
    }

    public function test_q10_un_parametre_ne_permet_pas_de_lire_une_autre_cooperative(): void
    {
        $autre = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        Farmer::factory()->count(3)->create(['agribusiness_id' => $autre->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);
        Passport::actingAs($this->delegue);

        $this->getJson(self::QUOTA . '?agribusiness_id=' . trim((string) $autre->id))
            ->assertOk()
            ->assertJsonPath('data.agribusiness_id', trim((string) $this->coop->id))
            ->assertJsonPath('data.total_prefarmers', 0)
            ->assertJsonPath('data.count_prefarmers', 10);
    }
}
