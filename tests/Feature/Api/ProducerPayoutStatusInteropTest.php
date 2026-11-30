<?php

namespace Tests\Feature\Api;

use App\Models\Agribusiness;
use App\Models\ProducerPayoutStatus;
use App\Models\User;
use App\Services\PanelysPushClient;
use App\Support\InteroperabiliteAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Passport;
use Mockery;
use Tests\TestCase;

/**
 * ============================================================================
 *  GET producer-payout-status : L'ACCÈS DE LA COOPÉRATIVE À L'INTEROPÉRABILITÉ
 * ============================================================================
 *
 * Le mobile lit meta.interoperabilite pour orienter l'achat AVANT la pesée :
 *
 *   cooperative_ouverte -> true / false
 *   parcours            -> INTEROPERABILITE / DIRECT
 *
 * Toujours dans meta, y compris quand l'état Push est inconnu (data à null) :
 * l'accès de la coopérative, lui, est toujours connu.
 */
class ProducerPayoutStatusInteropTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;
    private Agribusiness $coop;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        // Aucune relecture réelle chez Push pendant les tests.
        $client = Mockery::mock(PanelysPushClient::class);
        $client->shouldReceive('producerPayoutStatus')->andReturn(['success' => false]);
        $this->app->instance(PanelysPushClient::class, $client);

        $this->coop = Agribusiness::factory()->create();

        // Ouverte par défaut dans ce fichier ; fermer() la retire de la liste.
        config(['interoperabilite.cooperatives_ouvertes' => [$this->coop->reference]]);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $this->coop->id,
        ]);

        Passport::actingAs($this->delegue);
    }

    private function etatPushConnu(): void
    {
        ProducerPayoutStatus::applySnapshot([
            'serviceCode' => ProducerPayoutStatus::serviceCode(),
            'paymentOpen' => true,
            'generatedAt' => now()->toIso8601String(),
            'operators' => [],
        ], ProducerPayoutStatus::SOURCE_PULL);

        Cache::flush();
    }

    /** La liste de config ne contient qu'une AUTRE coopérative. */
    private function fermer(): void
    {
        config(['interoperabilite.cooperatives_ouvertes' => ['SC999999']]);
    }

    public function test_cooperative_ouverte_parcours_interoperabilite(): void
    {
        $this->etatPushConnu();

        $this->getJson('/api/v1/producer-payout-status')
            ->assertOk()
            ->assertJsonPath('meta.interoperabilite.cooperative_ouverte', true)
            ->assertJsonPath('meta.interoperabilite.parcours', InteroperabiliteAccess::PARCOURS_INTEROPERABILITE);
    }

    public function test_cooperative_fermee_parcours_direct(): void
    {
        $this->etatPushConnu();
        $this->fermer();

        $this->getJson('/api/v1/producer-payout-status')
            ->assertOk()
            ->assertJsonPath('meta.interoperabilite.cooperative_ouverte', false)
            ->assertJsonPath('meta.interoperabilite.parcours', InteroperabiliteAccess::PARCOURS_DIRECT);
    }

    /** Sans changement de version, le mobile garderait sa copie où le Mobile Money est permis. */
    public function test_fermer_la_cooperative_change_la_version(): void
    {
        $this->etatPushConnu();
        $avant = $this->getJson('/api/v1/producer-payout-status')->json('meta.version');

        $this->fermer();
        // Comme une nouvelle requête en production : utilisateur rechargé, sans
        // la relation agribusiness mise en cache par la première requête.
        Passport::actingAs($this->delegue->fresh());
        $apres = $this->getJson('/api/v1/producer-payout-status')->json('meta.version');

        $this->assertNotNull($avant);
        $this->assertNotSame($avant, $apres);
    }

    /** État Push inconnu : data reste null (contrat existant), l'accès arrive quand même. */
    public function test_etat_push_inconnu_l_acces_est_quand_meme_renvoye(): void
    {
        $this->fermer();

        $this->getJson('/api/v1/producer-payout-status')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.interoperabilite.cooperative_ouverte', false)
            ->assertJsonPath('meta.interoperabilite.parcours', InteroperabiliteAccess::PARCOURS_DIRECT);
    }

    /** Un compte sans coopérative (PARTNER, PANELYS…) n'est pas concerné. */
    public function test_compte_sans_cooperative_reste_ouvert(): void
    {
        $this->delegue->update(['agribusiness_id' => null]);
        Passport::actingAs($this->delegue->fresh());

        $this->getJson('/api/v1/producer-payout-status')
            ->assertOk()
            ->assertJsonPath('meta.interoperabilite.cooperative_ouverte', true);
    }
}
