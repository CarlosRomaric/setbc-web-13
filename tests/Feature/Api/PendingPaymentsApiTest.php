<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * GET /api/v1/pending-payments renvoie years.pending_payments_count des
 * campagnes en cours, telle qu'elle est stockée.
 */
class PendingPaymentsApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Neutralise les campagnes en cours déjà présentes dans la base de test.
        Year::query()->where('state', 1)->update(['state' => 2]);
    }

    public function test_sans_authentification_la_route_est_refusee(): void
    {
        $this->getJson('/api/v1/pending-payments')->assertStatus(401);
    }

    public function test_renvoie_la_valeur_stockee_des_campagnes_en_cours_et_le_total(): void
    {
        Passport::actingAs(User::factory()->create());

        $cacao = Year::factory()->current()->create(['pending_payments_count' => 12]);
        $cafe = Year::factory()->current()->create(['pending_payments_count' => 5]);
        Year::factory()->past()->create(['pending_payments_count' => 99]);

        $reponse = $this->getJson('/api/v1/pending-payments')->assertOk();

        $reponse->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 17)
            ->assertJsonCount(2, 'data.campaigns');

        $parId = collect($reponse->json('data.campaigns'))->keyBy('year_id');
        // L'id est un objet Uuid (voir App\Models\Model::boot) : on le caste.
        $this->assertSame(12, $parId[(string) $cacao->id]['pending_payments_count']);
        $this->assertSame(5, $parId[(string) $cafe->id]['pending_payments_count']);
    }

    /**
     * La base elle-même refuse un nombre négatif (contrainte CHECK) : c'est ce
     * qui protège SQL Server, où la colonne n'est pas non signée.
     */
    public function test_la_base_refuse_un_nombre_negatif(): void
    {
        $year = Year::factory()->create();

        $this->expectException(\Illuminate\Database\QueryException::class);

        \Illuminate\Support\Facades\DB::table('years')
            ->where('id', $year->id)
            ->update(['pending_payments_count' => -1]);
    }

    /** Le mobile reçoit des entiers JSON, jamais des chaînes (cas du pilote sqlsrv). */
    public function test_les_nombres_sont_des_entiers_json(): void
    {
        Passport::actingAs(User::factory()->create());
        Year::factory()->current()->create(['pending_payments_count' => 3]);

        $json = $this->getJson('/api/v1/pending-payments')->assertOk()->json('data');

        $this->assertIsInt($json['total']);
        $this->assertIsInt($json['campaigns'][0]['pending_payments_count']);
    }

    public function test_sans_campagne_en_cours_le_total_vaut_zero(): void
    {
        Passport::actingAs(User::factory()->create());

        $this->getJson('/api/v1/pending-payments')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonCount(0, 'data.campaigns');
    }
}
