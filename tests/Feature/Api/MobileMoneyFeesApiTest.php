<?php

namespace Tests\Feature\Api;

use App\Models\MobileMoneyFee;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'API DES FRAIS MOBILE MONEY (côté application mobile)
 * ============================================================================
 *
 * Deux endpoints, deux usages :
 *
 *   GET /api/v1/mobile-money/fees        -> toute la grille + une « version », à
 *                                           garder en local pour l'afficher HORS
 *                                           LIGNE (le cas normal en brousse).
 *   GET /api/v1/mobile-money/fees/quote  -> les frais d'un montant précis.
 *
 * ⚠️ Ces frais sont INFORMATIFS : rien n'est prélevé, rien n'est retranché du
 * montant versé au producteur. L'API ne fait qu'informer.
 */
class MobileMoneyFeesApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // La grille est mise en cache : sans ce vidage, un test lirait celle du
        // test précédent.
        Cache::forget(MobileMoneyFee::CACHE_KEY);
    }

    /** Le délégué sur le terrain : c'est lui qui consulte les frais. */
    private function delegue(): User
    {
        return User::factory()->create(['type' => 'DELEGUE']);
    }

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
    // LA PORTE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI GARDE LA PORTE FERMÉE.
     *
     * Le groupe « v1/ » de routes/api.php ne porte AUCUN middleware
     * d'authentification : c'est le contrôleur qui déclare auth:api. L'oublier ne
     * provoque aucune erreur — l'endpoint devient simplement public. Ce test est
     * ce qui s'en aperçoit.
     */
    public function test_un_appel_non_authentifie_est_refuse(): void
    {
        $this->getJson('/api/v1/mobile-money/fees')->assertUnauthorized();
        $this->getJson('/api/v1/mobile-money/fees/quote?amount=10000')->assertUnauthorized();
    }

    // ------------------------------------------------------------------------
    // LA GRILLE COMPLÈTE
    // ------------------------------------------------------------------------

    public function test_la_grille_renvoie_les_regles_actives_avec_leur_version(): void
    {
        $this->fee(['operator' => 'ORANGE', 'fixed_amount' => 100, 'label' => 'Frais Orange Money']);
        Passport::actingAs($this->delegue());

        $response = $this->getJson('/api/v1/mobile-money/fees');

        $response->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('data.0.operator', 'ORANGE')
            ->assertJsonPath('data.0.fixed_amount', 100)
            ->assertJsonPath('data.0.label', 'Frais Orange Money')
            ->assertJsonPath('meta.currency', 'XOF');

        // La « version » est ce qui permet au mobile de savoir s'il doit
        // retélécharger : sans elle, la copie hors ligne ne peut pas se tenir à jour.
        $this->assertNotEmpty($response->json('meta.version'));
    }

    /** Une règle désactivée n'est pas envoyée aux appareils. */
    public function test_la_grille_ignore_les_regles_desactivees(): void
    {
        $this->fee(['operator' => 'ORANGE', 'fixed_amount' => 100, 'is_active' => false]);
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/mobile-money/fees')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    // ------------------------------------------------------------------------
    // LE CALCUL D'UN MONTANT
    // ------------------------------------------------------------------------

    public function test_le_calcul_renvoie_les_frais_et_le_total(): void
    {
        $this->fee(['operator' => 'ORANGE', 'kind' => MobileMoneyFee::KIND_MIXED, 'fixed_amount' => 100, 'percent_rate' => 1]);
        Passport::actingAs($this->delegue());

        // 100 F + 1 % de 50 000 F (= 500 F) = 600 F de frais.
        $this->getJson('/api/v1/mobile-money/fees/quote?amount=50000&operator=ORANGE')
            ->assertOk()
            ->assertJsonPath('data.fee', 600)
            ->assertJsonPath('data.amount', 50000)
            // Le total est INFORMATIF : montant + frais. Le producteur reçoit bien
            // ses 50 000 F, on ne retranche rien.
            ->assertJsonPath('data.total', 50600);
    }

    /**
     * L'opérateur peut être déduit du numéro : le mobile connaît toujours le
     * numéro saisi par le délégué, rarement l'opérateur. 07… -> Orange.
     */
    public function test_l_operateur_est_deduit_du_numero_quand_il_n_est_pas_fourni(): void
    {
        $this->fee(['operator' => null, 'fixed_amount' => 500]);
        $this->fee(['operator' => 'ORANGE', 'fixed_amount' => 100]);
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/mobile-money/fees/quote?amount=10000&phone=0700000001')
            ->assertOk()
            ->assertJsonPath('data.fee', 100)
            ->assertJsonPath('data.operator', 'ORANGE');
    }

    /**
     * Aucune règle ne couvre ce montant : on répond 200 avec data à null, et NON
     * une erreur.
     *
     * Une erreur ferait apparaître un message rouge au délégué pour une grille
     * simplement incomplète. Et surtout, on ne répond jamais « 0 F » : ce serait
     * affirmer que le transfert est gratuit, et le producteur le croirait.
     */
    public function test_sans_regle_correspondante_la_reponse_est_vide_et_non_une_erreur(): void
    {
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/mobile-money/fees/quote?amount=10000')
            ->assertOk()
            ->assertJson(['success' => true, 'data' => null]);
    }

    // ------------------------------------------------------------------------
    // LA VALIDATION
    // ------------------------------------------------------------------------

    public function test_le_montant_est_obligatoire(): void
    {
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/mobile-money/fees/quote')
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');
    }

    /** Un opérateur inconnu est refusé plutôt que silencieusement ignoré. */
    public function test_un_operateur_inconnu_est_refuse(): void
    {
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/mobile-money/fees/quote?amount=10000&operator=WAVE')
            ->assertStatus(422)
            ->assertJsonValidationErrors('operator');
    }
}
