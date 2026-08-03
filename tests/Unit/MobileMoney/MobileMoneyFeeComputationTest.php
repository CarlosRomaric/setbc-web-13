<?php

namespace Tests\Unit\MobileMoney;

use App\Models\MobileMoneyFee;
use PHPUnit\Framework\TestCase;

/**
 * ============================================================================
 *  LE CALCUL D'UNE RÈGLE DE FRAIS MOBILE MONEY
 * ============================================================================
 *
 * Ici on ne teste QU'UNE règle à la fois, appliquée à un montant. Choisir la
 * bonne règle parmi toute la grille est une autre question, testée ailleurs
 * (FeeCalculatorResolutionTest).
 *
 * Aucune base de données : on construit des règles en mémoire. Ce sont des tests
 * d'arithmétique, ils doivent rester instantanés.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CES TESTS COMPTENT
 * ----------------------------------------------------------------------------
 *
 * Ces montants sont affichés à des producteurs, sur le terrain, au moment où ils
 * vendent leur récolte. Une erreur d'arrondi ou un plafond ignoré, et c'est la
 * parole de la coopérative qui est mise en doute devant le vendeur — pour une
 * ligne de code que personne n'aura vue passer.
 */
class MobileMoneyFeeComputationTest extends TestCase
{
    /** Fabrique une règle en mémoire, sans toucher à la base. */
    private function rule(array $attributes): MobileMoneyFee
    {
        return new MobileMoneyFee(array_merge([
            'kind' => MobileMoneyFee::KIND_FIXED,
            'min_amount' => 0,
            'max_amount' => null,
            'fixed_amount' => 0,
            'percent_rate' => 0,
            'min_fee' => null,
            'max_fee' => null,
        ], $attributes));
    }

    // ------------------------------------------------------------------------
    // LES TROIS FORMES DE TARIF
    // ------------------------------------------------------------------------

    /** FIXED : les frais ne dépendent pas du montant. */
    public function test_un_tarif_fixe_vaut_le_meme_montant_quel_que_soit_l_achat(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_FIXED,
            'fixed_amount' => 100,
        ]);

        $this->assertSame(100, $rule->computeFee(1000));
        $this->assertSame(100, $rule->computeFee(500000));
    }

    /** PERCENT : les frais sont une part du montant. */
    public function test_un_tarif_en_pourcentage_suit_le_montant(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_PERCENT,
            'percent_rate' => 1.5,
        ]);

        // 1,5 % de 100 000 = 1 500.
        $this->assertSame(1500, $rule->computeFee(100000));
        $this->assertSame(150, $rule->computeFee(10000));
    }

    /**
     * ⚠️ LE TAUX EST UN POURCENTAGE, PAS UNE FRACTION.
     *
     * On saisit 1.5 pour 1,5 %, et non 0.015. C'est la convention retenue parce
     * que c'est ce que le gestionnaire lit sur la grille de l'opérateur : une
     * conversion mentale de moins, une erreur de saisie en moins.
     *
     * Ce test existe pour figer la convention. Si quelqu'un « corrige » un jour la
     * division par 100 dans computeFee, les frais seraient divisés par cent et
     * personne ne s'en apercevrait avant le terrain.
     */
    public function test_le_taux_se_lit_en_pourcentage_et_non_en_fraction(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_PERCENT,
            'percent_rate' => 1,
        ]);

        // 1 (= 1 %) de 10 000 F, c'est 100 F. Si le taux était lu comme une
        // fraction, on obtiendrait 10 000 F de frais sur un achat de 10 000 F.
        $this->assertSame(100, $rule->computeFee(10000));
    }

    /** MIXED : la part fixe ET le pourcentage s'additionnent. */
    public function test_un_tarif_mixte_additionne_la_part_fixe_et_le_pourcentage(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_MIXED,
            'fixed_amount' => 100,
            'percent_rate' => 1,
        ]);

        // 100 F + 1 % de 50 000 F (= 500 F) = 600 F.
        $this->assertSame(600, $rule->computeFee(50000));
    }

    // ------------------------------------------------------------------------
    // LES BORNES
    // ------------------------------------------------------------------------

    /**
     * Le plafond s'applique APRÈS le calcul : « 1 %, au maximum 2 000 F ».
     * C'est le cas le plus fréquent chez les opérateurs, et celui qu'on oublie.
     */
    public function test_le_plafond_ecrete_les_frais_des_gros_montants(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_PERCENT,
            'percent_rate' => 1,
            'max_fee' => 2000,
        ]);

        // 1 % de 100 000 = 1 000 : sous le plafond, rien ne bouge.
        $this->assertSame(1000, $rule->computeFee(100000));

        // 1 % de 1 000 000 = 10 000 : écrêté à 2 000.
        $this->assertSame(2000, $rule->computeFee(1000000));
    }

    /** Le plancher relève les frais des tout petits montants. */
    public function test_le_plancher_releve_les_frais_des_petits_montants(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_PERCENT,
            'percent_rate' => 1,
            'min_fee' => 50,
        ]);

        // 1 % de 1 000 = 10, relevé au plancher de 50.
        $this->assertSame(50, $rule->computeFee(1000));

        // 1 % de 100 000 = 1 000 : bien au-dessus du plancher.
        $this->assertSame(1000, $rule->computeFee(100000));
    }

    /**
     * Le franc CFA n'a pas de centimes : les frais sont arrondis au franc le plus
     * proche. Sans cet arrondi, l'application mobile afficherait « 137,25 F », un
     * montant qui n'existe pas.
     */
    public function test_les_frais_sont_arrondis_au_franc(): void
    {
        $rule = $this->rule([
            'kind' => MobileMoneyFee::KIND_PERCENT,
            'percent_rate' => 1.5,
        ]);

        // 1,5 % de 9 150 = 137,25 -> 137.
        $this->assertSame(137, $rule->computeFee(9150));

        // 1,5 % de 9 190 = 137,85 -> 138.
        $this->assertSame(138, $rule->computeFee(9190));
    }

    // ------------------------------------------------------------------------
    // LES TRANCHES
    // ------------------------------------------------------------------------

    /** Les bornes de la tranche sont INCLUSES : 5 000 appartient à « 0 – 5 000 ». */
    public function test_les_bornes_de_la_tranche_sont_incluses(): void
    {
        $rule = $this->rule(['min_amount' => 1000, 'max_amount' => 5000]);

        $this->assertFalse($rule->coversAmount(999));
        $this->assertTrue($rule->coversAmount(1000));
        $this->assertTrue($rule->coversAmount(5000));
        $this->assertFalse($rule->coversAmount(5001));
    }

    /** Une tranche sans borne haute couvre tout ce qui est au-dessus. */
    public function test_une_tranche_sans_borne_haute_va_jusqu_a_l_infini(): void
    {
        $rule = $this->rule(['min_amount' => 500000, 'max_amount' => null]);

        $this->assertFalse($rule->coversAmount(499999));
        $this->assertTrue($rule->coversAmount(500000));
        $this->assertTrue($rule->coversAmount(999999999));
    }
}
