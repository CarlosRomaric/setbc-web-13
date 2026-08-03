<?php

namespace Tests\Feature\Api;

use App\Models\Fee;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'API DU BARÈME DES FRAIS (côté application mobile)
 * ============================================================================
 *
 *   GET /api/v1/fees
 *
 * Renvoie les frais d'un règlement Mobile Money, ceux d'un règlement sur la carte
 * push, et le total d'un règlement MIXTE — plus une « version » que le mobile
 * garde avec sa copie locale pour savoir s'il doit retélécharger.
 *
 * ⚠️ Ces frais sont INFORMATIFS : rien n'est prélevé, rien n'est retranché du
 * montant versé au producteur. L'API ne fait qu'informer.
 */
class FeesApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Le barème est mis en cache : sans ce vidage, un test lirait celui du
        // test précédent.
        Cache::forget(Fee::CACHE_KEY);
    }

    /** Le délégué sur le terrain : c'est lui qui consulte les frais. */
    private function delegue(): User
    {
        return User::factory()->create(['type' => 'DELEGUE']);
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
        $this->getJson('/api/v1/fees')->assertUnauthorized();
    }

    // ------------------------------------------------------------------------
    // LE BARÈME
    // ------------------------------------------------------------------------

    public function test_le_bareme_en_vigueur_est_renvoye_avec_sa_version(): void
    {
        Fee::create([
            'fees_mobile_money' => 100,
            'fees_push' => 50,
            'is_active' => true,
        ]);
        Passport::actingAs($this->delegue());

        $response = $this->getJson('/api/v1/fees');

        $response->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('data.fees_mobile_money', 100)
            ->assertJsonPath('data.fees_push', 50)
            ->assertJsonPath('data.currency', 'XOF');

        // La « version » est ce qui permet au mobile de savoir s'il doit
        // retélécharger : sans elle, la copie hors ligne ne peut pas se tenir à jour.
        $this->assertNotEmpty($response->json('meta.version'));
    }

    /**
     * Un règlement MIXTE sollicite les deux canaux : les deux frais s'additionnent.
     *
     * Le total est calculé côté serveur pour que le mobile n'ait pas à
     * réimplémenter la règle — deux implémentations, ce sont deux occasions de
     * diverger, et c'est le producteur qui verrait la différence.
     */
    public function test_le_reglement_mixte_additionne_les_deux_frais(): void
    {
        Fee::create([
            'fees_mobile_money' => 100,
            'fees_push' => 50,
            'is_active' => true,
        ]);
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/fees')
            ->assertOk()
            ->assertJsonPath('data.fees_mixte', 150);
    }

    /** Un barème passé dans l'historique n'est plus envoyé aux appareils. */
    public function test_un_bareme_retire_n_est_plus_renvoye(): void
    {
        Fee::create([
            'fees_mobile_money' => 100,
            'fees_push' => 50,
            'is_active' => false,
        ]);
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/fees')
            ->assertOk()
            ->assertJson(['success' => true, 'data' => null]);
    }

    /**
     * Aucun barème saisi : on répond 200 avec data à null, et NON une erreur.
     *
     * Une erreur ferait apparaître un message rouge au délégué pour un barème
     * simplement pas encore renseigné. Et surtout, on ne répond jamais « 0 F » :
     * ce serait affirmer que le règlement est gratuit, et le producteur le croirait.
     */
    public function test_sans_bareme_la_reponse_est_vide_et_non_une_erreur(): void
    {
        Passport::actingAs($this->delegue());

        $this->getJson('/api/v1/fees')
            ->assertOk()
            ->assertJson(['success' => true, 'data' => null]);
    }
}
