<?php

namespace Tests\Feature\MobileMoney;

use App\Models\MobileMoneyFee;
use App\Services\MobileMoney\FeeCalculator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * ============================================================================
 *  CHOISIR LA BONNE RÈGLE DANS LA GRILLE DES FRAIS
 * ============================================================================
 *
 * Le calcul d'une règle isolée est testé ailleurs (MobileMoneyFeeComputationTest).
 * Ici on teste la question d'avant : PARMI toutes les règles saisies, laquelle
 * s'applique à ce montant, chez cet opérateur ?
 *
 * C'est le point où une grille se met à mentir sans prévenir. Deux règles qui se
 * chevauchent donnent toujours un résultat — simplement, ce n'est pas forcément
 * celui que le gestionnaire croyait avoir saisi. Ces tests figent l'ordre de
 * priorité pour qu'il reste explicable :
 *
 *   1. le tarif de L'OPÉRATEUR l'emporte sur la règle générale ;
 *   2. à égalité, la tranche la plus haute (la plus précise) l'emporte.
 */
class FeeCalculatorResolutionTest extends TestCase
{
    use DatabaseTransactions;

    private FeeCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ La grille est mise en cache (une requête SQL par synchro d'appareil,
        // sinon). Sans ce vidage, un test verrait la grille du test précédent et
        // échouerait pour une raison introuvable.
        Cache::forget(MobileMoneyFee::CACHE_KEY);

        $this->calculator = new FeeCalculator();
    }

    /** Enregistre une règle dans la grille. */
    private function fee(array $attributes): MobileMoneyFee
    {
        return MobileMoneyFee::create(array_merge([
            'operator' => null,
            'kind' => MobileMoneyFee::KIND_FIXED,
            'min_amount' => 0,
            'max_amount' => null,
            'fixed_amount' => 0,
            'percent_rate' => 0,
            'is_active' => true,
        ], $attributes));
    }

    // ------------------------------------------------------------------------
    // L'ORDRE DE PRIORITÉ
    // ------------------------------------------------------------------------

    /**
     * Le tarif nommé d'un opérateur l'emporte sur la règle générale.
     *
     * La règle générale est un REPLI : elle sert aux opérateurs dont on n'a pas
     * saisi la grille. Si elle l'emportait, saisir le tarif réel d'Orange
     * n'aurait aucun effet visible — le pire des bugs, celui qui ne se voit pas.
     */
    public function test_le_tarif_de_l_operateur_l_emporte_sur_la_regle_generale(): void
    {
        $this->fee(['operator' => null, 'fixed_amount' => 500]);
        $this->fee(['operator' => 'ORANGE', 'fixed_amount' => 100]);

        $this->assertSame(100, $this->calculator->quote(10000, 'ORANGE')->fee);
    }

    /** Un opérateur sans tarif propre retombe sur la règle générale. */
    public function test_un_operateur_sans_tarif_propre_retombe_sur_la_regle_generale(): void
    {
        $this->fee(['operator' => null, 'fixed_amount' => 500]);
        $this->fee(['operator' => 'ORANGE', 'fixed_amount' => 100]);

        $this->assertSame(500, $this->calculator->quote(10000, 'MTN')->fee);
    }

    /** Une règle nommée ne déborde jamais sur un autre opérateur. */
    public function test_le_tarif_d_un_operateur_ne_s_applique_pas_a_un_autre(): void
    {
        $this->fee(['operator' => 'ORANGE', 'fixed_amount' => 100]);

        // Aucune règle générale : MTN n'est couvert par rien.
        $this->assertNull($this->calculator->quote(10000, 'MTN'));
    }

    // ------------------------------------------------------------------------
    // LES TRANCHES
    // ------------------------------------------------------------------------

    /** Chaque tranche applique son propre tarif. */
    public function test_chaque_tranche_applique_son_tarif(): void
    {
        $this->fee(['min_amount' => 0, 'max_amount' => 5000, 'fixed_amount' => 25]);
        $this->fee(['min_amount' => 5001, 'max_amount' => 10000, 'fixed_amount' => 50]);
        $this->fee(['min_amount' => 10001, 'max_amount' => null, 'fixed_amount' => 100]);

        $this->assertSame(25, $this->calculator->quote(3000)->fee);
        $this->assertSame(50, $this->calculator->quote(7000)->fee);
        $this->assertSame(100, $this->calculator->quote(999999)->fee);

        // Les bornes elles-mêmes, là où se logent les erreurs de saisie.
        $this->assertSame(25, $this->calculator->quote(5000)->fee);
        $this->assertSame(50, $this->calculator->quote(5001)->fee);
    }

    /**
     * Quand deux tranches se recouvrent, la plus haute (la plus précise) gagne.
     *
     * Cas réel : une règle « à partir de 0 » saisie au départ, puis une règle
     * « à partir de 500 000 » ajoutée plus tard sans retoucher la première. Le
     * gestionnaire attend que la seconde s'applique aux gros montants.
     */
    public function test_entre_deux_tranches_qui_se_recouvrent_la_plus_haute_gagne(): void
    {
        $this->fee(['min_amount' => 0, 'max_amount' => null, 'fixed_amount' => 100]);
        $this->fee(['min_amount' => 500000, 'max_amount' => null, 'fixed_amount' => 1000]);

        $this->assertSame(100, $this->calculator->quote(400000)->fee);
        $this->assertSame(1000, $this->calculator->quote(600000)->fee);
    }

    // ------------------------------------------------------------------------
    // LES CAS OÙ L'ON NE RÉPOND PAS
    // ------------------------------------------------------------------------

    /**
     * Aucune règle ne couvre ce montant -> on renvoie null, pas zéro.
     *
     * Zéro est une AFFIRMATION : « ce transfert est gratuit ». Le producteur y
     * croirait. Null dit « je ne sais pas », et le mobile masque la ligne.
     */
    public function test_sans_regle_correspondante_on_ne_repond_pas_zero_mais_rien(): void
    {
        $this->fee(['min_amount' => 0, 'max_amount' => 5000, 'fixed_amount' => 25]);

        $this->assertNull($this->calculator->quote(20000));
    }

    /** Une règle désactivée sort de la grille. */
    public function test_une_regle_desactivee_ne_s_applique_plus(): void
    {
        $this->fee(['fixed_amount' => 100, 'is_active' => false]);

        $this->assertNull($this->calculator->quote(10000));
    }

    /**
     * L'empreinte de la grille change dès qu'une règle change.
     *
     * C'est ce qui permet à l'application mobile de savoir qu'elle doit
     * retélécharger. Si l'empreinte restait figée, les appareils garderaient
     * indéfiniment l'ancien tarif — sans aucune erreur nulle part.
     */
    public function test_l_empreinte_de_la_grille_change_quand_un_tarif_change(): void
    {
        $rule = $this->fee(['fixed_amount' => 100]);
        $before = $this->calculator->version();

        // On force une date de modification différente : sans cela, deux
        // enregistrements dans la même seconde donneraient la même empreinte.
        $rule->update(['fixed_amount' => 200, 'updated_at' => now()->addMinute()]);

        $this->assertNotSame($before, $this->calculator->version());
    }
}
