<?php

namespace Tests\Feature\Purchase;

use App\Models\Purchase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  « TOTAL » OU « MIXTE » : L'ACHAT A-T-IL ÉTÉ RÉGLÉ ENTIÈREMENT PAR LE CANAL ?
 * ============================================================================
 *
 * ⚠️ TOUT ACHAT MOBILE MONEY ÉTAIT CLASSÉ « MIXTE ».
 *
 * L'attribut comparait « amount_push » à la somme des pesées. Or sur un achat
 * Mobile Money, amount_push vaut TOUJOURS zéro : rien ne transite par le compte
 * push, tout passe par le dépôt. Zéro n'étant jamais égal au total, un achat
 * réglé à 100 % sur le téléphone — pas un franc de la main à la main — était
 * annoncé comme partiellement payé en espèces.
 *
 * ⚠️ ET L'ERREUR VOYAGEAIT : « purchase_type » est ajouté à chaque
 * sérialisation ($appends), donc il partait faux dans les réponses d'API comme
 * à l'écran.
 *
 * Ces tests fixent la règle des DEUX côtés à la fois : le canal Mobile Money
 * doit être lu correctement, et le canal push ne doit pas avoir bougé.
 */
class PurchaseTypeAttributeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Un achat, avec une pesée dont le montant fait le total.
     *
     * ⚠️ La pesée est insérée par le query builder, jamais par le modèle :
     * créer un PurchaseItem dans un test fait mourir PHP à l'extinction, ses
     * $appends déclenchant des requêtes hors du cycle de vie normal.
     */
    private function achat(array $attributs, int $totalDesPesees): Purchase
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create();
        $year = \App\Models\Year::factory()->create();

        $achat = Purchase::forceCreate(array_merge([
            'reference' => 'P-TYPE-' . Str::random(6),
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'PAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'total_weight' => 5,
        ], $attributs));

        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => 'TYPE-' . Str::random(6),
            'weight' => 5,
            'amount' => $totalDesPesees,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $achat->fresh();
    }

    /**
     * ⚠️ LE CAS DU DÉFAUT : réglé entièrement sur le téléphone, annoncé « mixte ».
     */
    public function test_un_achat_mobile_money_integral_est_total(): void
    {
        $achat = $this->achat([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'deposit_amount' => 70000,
            'cash_amount' => 0,
            'amount_push' => 0,
        ], 70000);

        $this->assertSame(
            'total',
            $achat->purchase_type,
            "Un achat regle a 100 % sur le telephone est annonce comme partiellement en especes."
        );
    }

    /** Et un achat Mobile Money dont une part est passée en espèces reste « mixte ». */
    public function test_un_achat_mobile_money_mixte_reste_mixte(): void
    {
        $achat = $this->achat([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'deposit_amount' => 30000,
            'cash_amount' => 40000,
            'amount_push' => 0,
        ], 70000);

        $this->assertSame('mixte', $achat->purchase_type);
    }

    /**
     * ⚠️ LE CANAL PUSH NE DOIT PAS AVOIR BOUGÉ.
     *
     * Le correctif touche une méthode que tous les achats traversent. Le risque
     * n'est pas que le Mobile Money soit mal lu — c'est testé juste au-dessus —
     * mais que le chemin historique se mette à mentir à son tour.
     */
    public function test_un_achat_push_integral_reste_total(): void
    {
        $achat = $this->achat([
            'gateway' => null,
            'amount_push' => 9000,
            'cash_amount' => 0,
        ], 9000);

        $this->assertSame('total', $achat->purchase_type);
    }

    /** Et un achat push dont une part est passée en espèces reste « mixte ». */
    public function test_un_achat_push_mixte_reste_mixte(): void
    {
        $achat = $this->achat([
            'gateway' => null,
            'amount_push' => 2000,
            'cash_amount' => 2000,
        ], 4000);

        $this->assertSame('mixte', $achat->purchase_type);
    }

    /**
     * L'attribut part dans CHAQUE sérialisation : c'est par là que l'erreur
     * atteignait les réponses d'API, et pas seulement l'écran.
     */
    public function test_le_type_part_dans_la_serialisation(): void
    {
        $achat = $this->achat([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'deposit_amount' => 70000,
            'cash_amount' => 0,
            'amount_push' => 0,
        ], 70000);

        $this->assertSame('total', $achat->toArray()['purchase_type']);
    }
}
