<?php

namespace Tests\Feature\Chargement;

use App\Models\Chargement;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  GET /api/v1/chargements/{reference}/refresh : LA LISTE DES SACS DU TPE
 * ============================================================================
 *
 * Le TPE du magasinier recharge un chargement en pause par cet appel. Il
 * faisait 2 requêtes par sac : 62 s pour les 844 sacs de
 * CHRG-81-00012957-05-35 (18/11/2026), alors que le TPE abandonne vers 30 s.
 * La liste est maintenant lue en quelques requêtes, quel que soit le nombre de
 * sacs. La réponse ne change pas : l'app V 1.28.2 la lit telle quelle.
 */
class RafraichirChargementTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    private array $clesRedis = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
    }

    protected function tearDown(): void
    {
        foreach ($this->clesRedis as $cle) {
            Redis::del($cle);
        }

        parent::tearDown();
    }

    public function test_sans_liste_redis_les_sacs_sont_lus_en_base(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000601' => 60, '07242500000602' => 62.5]);
        $chargement = $this->chargementScanne(['07242500000601', '07242500000602'], 'En pause');

        $reponse = $this->rafraichir($chargement)->assertOk();

        $reponse->assertJsonPath('reference', $chargement->reference);
        $reponse->assertJsonPath('status', 'En pause');
        $sacs = collect($reponse->json('sealeds'))->sortBy('code')->values()->all();
        $this->assertCount(2, $sacs);
        $this->assertSame('07242500000601', $sacs[0]['code']);
        $this->assertEquals(60, $sacs[0]['weight']);
        $this->assertEquals(62.5, $sacs[1]['weight']);
        foreach ($sacs as $sac) {
            $this->assertSame((string) $achat->id, (string) $sac['purchase_id']);
            $this->assertSame((string) $chargement->id, (string) $sac['chargement_id']);
            $this->assertSame((string) $this->magasin->id, (string) $sac['storage_id']);
            $this->assertSame('CORRECT', $sac['status']);
        }
    }

    public function test_la_liste_redis_prime_sur_la_base_et_garde_son_ordre(): void
    {
        $this->acheter($this->delegueA, ['07242500000611' => 60, '07242500000612' => 61, '07242500000613' => 62]);
        // En base un seul sac ; le TPE en a scanné trois (zset alimenté par findByCode).
        $chargement = $this->chargementScanne(['07242500000611'], 'En pause');
        $this->listeRedis($chargement, ['07242500000613', '07242500000611', '07242500000612']);

        $reponse = $this->rafraichir($chargement)->assertOk();

        $this->assertSame(
            ['07242500000613', '07242500000611', '07242500000612'],
            array_column($reponse->json('sealeds'), 'code')
        );
    }

    public function test_un_scelle_vendu_dans_deux_achats_porte_le_poids_cumule(): void
    {
        $this->acheter($this->delegueA, ['07242500000621' => 60, '07242500000622' => 55]);
        $this->acheter($this->delegueB, ['07242500000621' => 40]);
        $chargement = $this->chargementScanne(['07242500000621', '07242500000622'], 'En pause');

        $poids = collect($this->rafraichir($chargement)->assertOk()->json('sealeds'))->pluck('weight', 'code');

        $this->assertEquals(100, $poids['07242500000621']);
        $this->assertEquals(55, $poids['07242500000622']);
    }

    public function test_un_code_sans_achat_rend_l_erreur_400_du_tpe(): void
    {
        $this->acheter($this->delegueA, ['07242500000631' => 60]);
        $chargement = $this->chargementScanne(['07242500000631'], 'En pause');
        $this->listeRedis($chargement, ['07242500000631', '07242500000639']);

        $this->rafraichir($chargement)
            ->assertOk()
            ->assertJsonPath('code', 400)
            ->assertJsonPath('message', 'Purchase Item with code 07242500000639is not found');
    }

    public function test_le_nombre_de_requetes_ne_depend_plus_du_nombre_de_sacs(): void
    {
        $sacs = [];
        for ($i = 0; $i < 60; $i++) {
            $sacs[sprintf('0724250000%04d', 7000 + $i)] = 60;
        }
        $this->acheter($this->delegueA, $sacs);
        $chargement = $this->chargementScanne(array_keys($sacs), 'En pause');

        Passport::actingAs($this->compte('MAGASINIER', $this->coop));
        DB::enableQueryLog();
        $reponse = $this->getJson('/api/v1/chargements/' . $chargement->reference . '/refresh');
        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        $reponse->assertOk();
        $this->assertCount(60, $reponse->json('sealeds'));
        $this->assertLessThan(10, $requetes, "refresh a fait {$requetes} requêtes pour 60 sacs");
    }

    public function test_un_compte_qui_n_est_pas_magasinier_est_refuse(): void
    {
        $this->acheter($this->delegueA, ['07242500000641' => 60]);
        $chargement = $this->chargementScanne(['07242500000641'], 'En pause');

        Passport::actingAs($this->compte('ADG', $this->coop));
        $this->getJson('/api/v1/chargements/' . $chargement->reference . '/refresh')->assertStatus(404);
    }

    private function rafraichir(Chargement $chargement)
    {
        Passport::actingAs($this->compte('MAGASINIER', $this->coop));

        return $this->getJson('/api/v1/chargements/' . $chargement->reference . '/refresh');
    }

    private function listeRedis(Chargement $chargement, array $codes): void
    {
        $cle = 'chrg:' . $chargement->reference;
        $this->clesRedis[] = $cle;
        Redis::del($cle);
        foreach ($codes as $rang => $code) {
            Redis::zadd($cle, $rang + 1, $code);
        }
    }
}
