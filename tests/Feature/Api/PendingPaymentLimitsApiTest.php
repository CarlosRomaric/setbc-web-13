<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * GET /api/v1/pending-payment-limits renvoie, pour chaque campagne en cours,
 * la limite de paiements en attente que le mobile ne doit pas dépasser.
 *   null = pas de limite ; 0 = aucun paiement en attente autorisé.
 */
class PendingPaymentLimitsApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Neutralise les campagnes en cours déjà présentes dans la base de test.
        Year::query()->where('state', 1)->update(['state' => 2]);
    }

    private function campagnes(): array
    {
        Passport::actingAs(User::factory()->create());

        return collect(
            $this->getJson('/api/v1/pending-payment-limits')->assertOk()->json('data.campaigns')
        )->keyBy('year_id')->all();
    }

    public function test_sans_authentification_la_route_est_refusee(): void
    {
        $this->getJson('/api/v1/pending-payment-limits')->assertStatus(401);
    }

    public function test_renvoie_la_limite_de_chaque_campagne_en_cours(): void
    {
        $cacao = Year::factory()->current()->create(['pending_payments_limit' => 10]);
        $cafe = Year::factory()->current()->create(['pending_payments_limit' => 4]);
        Year::factory()->past()->create(['pending_payments_limit' => 99]);

        $campagnes = $this->campagnes();

        // L'id est un objet Uuid (voir App\Models\Model::boot) : on le caste.
        $this->assertCount(2, $campagnes);
        $this->assertSame(10, $campagnes[(string) $cacao->id]['pending_payments_limit']);
        $this->assertSame(4, $campagnes[(string) $cafe->id]['pending_payments_limit']);
    }

    /** « Pas de limite » reste null : surtout pas 0, qui bloquerait tout le terrain. */
    public function test_une_campagne_sans_limite_renvoie_null(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => null]);

        $campagne = $this->campagnes()[(string) $year->id];

        $this->assertArrayHasKey('pending_payments_limit', $campagne);
        $this->assertNull($campagne['pending_payments_limit']);
    }

    /** 0 est une vraie limite (aucun paiement en attente autorisé), distincte de null. */
    public function test_une_limite_a_zero_reste_zero(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => 0]);

        $this->assertSame(0, $this->campagnes()[(string) $year->id]['pending_payments_limit']);
    }

    /** Le mobile reçoit des entiers JSON, jamais des chaînes (cas du pilote sqlsrv). */
    public function test_les_limites_sont_des_entiers_json(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => 3]);

        $this->assertIsInt($this->campagnes()[(string) $year->id]['pending_payments_limit']);
    }

    /** Pas de total : additionner la limite cacao et la limite café n'aurait pas de sens. */
    public function test_la_reponse_n_a_pas_de_total(): void
    {
        Year::factory()->current()->create(['pending_payments_limit' => 3]);
        Passport::actingAs(User::factory()->create());

        $data = $this->getJson('/api/v1/pending-payment-limits')->assertOk()->json('data');

        // assertJsonMissingPath n'existe pas sous Laravel 8 : vérification directe.
        $this->assertSame(['campaigns'], array_keys($data));
    }

    public function test_sans_campagne_en_cours_la_liste_est_vide(): void
    {
        Passport::actingAs(User::factory()->create());

        $this->getJson('/api/v1/pending-payment-limits')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data.campaigns');
    }

    /** L'ancienne adresse n'existe plus : le mobile ne doit pas s'y fier. */
    public function test_l_ancienne_adresse_n_existe_plus(): void
    {
        Passport::actingAs(User::factory()->create());

        $this->getJson('/api/v1/pending-payments')->assertNotFound();
    }

    /** La base refuse une limite négative (contrainte CHECK, qui protège SQL Server). */
    public function test_la_base_refuse_une_limite_negative(): void
    {
        $year = Year::factory()->create();

        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('years')->where('id', $year->id)->update(['pending_payments_limit' => -1]);
    }
}
