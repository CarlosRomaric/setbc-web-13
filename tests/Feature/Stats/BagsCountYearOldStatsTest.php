<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalnumberBagsYearOld().
 *
 * Variante « campagne passée précise » (l'id de campagne vient de la route).
 * Règles figées : COUNT DISTINCT des codes de purchase_items limité à years.id = $yearId,
 * avec périmètre :
 *  - admin/adg/superviseur coopérative : sa coopérative (+ filtre spéculation) ;
 *  - profil CONSEIL consultant une coop (session agribusiness_id) : cette coop (+ spéculation) ;
 *  - autres profils : filtre délégation si delegation_id renseigné, sinon toutes les coops.
 */
class BagsCountYearOldStatsTest extends TestCase
{
    use DatabaseTransactions;

    private function adminOf(Agribusiness $coop): User
    {
        $user = User::factory()->coop($coop)->create();
        $role = Role::firstOrCreate(['name' => 'ADMIN. COOPERATIVE']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function addBag(string $purchaseId, string $code): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchaseId,
            'code' => $code,
            'weight' => 60,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_admin_coop_compte_les_codes_de_la_campagne_passee_ciblee(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        // Campagne en cours requise par le constructeur du contrôleur (GetSelectedYear).
        Year::factory()->current()->forSpeculation($cacao)->create();
        $cible = Year::factory()->past()->forSpeculation($cacao)->create();
        $autre = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 codes sur la campagne ciblée...
        $achatCible = Purchase::factory()->byUser($delegue)->forYear($cible)->create();
        foreach (['A1', 'A2', 'A3'] as $code) {
            $this->addBag($achatCible->id, $code);
        }
        // ...2 codes sur une autre campagne (exclus par years.id)...
        $achatAutre = Purchase::factory()->byUser($delegue)->forYear($autre)->create();
        foreach (['Z1', 'Z2'] as $code) {
            $this->addBag($achatAutre->id, $code);
        }
        // ...1 code d'une autre coop sur la campagne ciblée (exclu par agribusiness).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutreCoop = Purchase::factory()->byUser($autreDelegue)->forYear($cible)->create();
        $this->addBag($achatAutreCoop->id, 'X1');

        $this->actingAs($admin);
        session(['speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBagsYearOld(request(), $cible->id)->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    public function test_conseil_consultant_une_coop_compte_les_codes_de_la_campagne_ciblee(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        // Campagne en cours requise par le constructeur du contrôleur (GetSelectedYear).
        Year::factory()->current()->forSpeculation($cacao)->create();
        $cible = Year::factory()->past()->forSpeculation($cacao)->create();
        $autre = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        $achatCible = Purchase::factory()->byUser($delegue)->forYear($cible)->create();
        foreach (['A1', 'A2', 'A3'] as $code) {
            $this->addBag($achatCible->id, $code);
        }
        $achatAutre = Purchase::factory()->byUser($delegue)->forYear($autre)->create();
        foreach (['Z1', 'Z2'] as $code) {
            $this->addBag($achatAutre->id, $code);
        }

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBagsYearOld(request(), $cible->id)->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    public function test_autre_profil_sans_delegation_compte_toutes_les_coops_de_la_campagne_ciblee(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        // Campagne en cours requise par le constructeur du contrôleur (GetSelectedYear).
        Year::factory()->current()->forSpeculation($cacao)->create();
        $cible = Year::factory()->past()->forSpeculation($cacao)->create();
        $autre = Year::factory()->past()->forSpeculation($cacao)->create();

        // Deux coops différentes sur la campagne ciblée : tout est compté (pas de filtre délégation).
        $coopA = Agribusiness::factory()->create();
        $delegueA = User::factory()->coop($coopA)->create(['type' => 'delegue']);
        $achatA = Purchase::factory()->byUser($delegueA)->forYear($cible)->create();
        foreach (['A1', 'A2'] as $code) {
            $this->addBag($achatA->id, $code);
        }

        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);
        $achatB = Purchase::factory()->byUser($delegueB)->forYear($cible)->create();
        $this->addBag($achatB->id, 'B1');

        // Bruit : autre campagne (exclue par years.id).
        $achatAutre = Purchase::factory()->byUser($delegueA)->forYear($autre)->create();
        $this->addBag($achatAutre->id, 'Z1');

        // Profil ni admin ni CONSEIL, sans délégation => aucun filtre de périmètre.
        $this->actingAs(User::factory()->create(['type' => 'AUTRES', 'delegation_id' => '']));
        session(['speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBagsYearOld(request(), $cible->id)->getData(true);

        // 2 codes coopA + 1 code coopB = 3.
        $this->assertEquals(3, $data['result']);
    }
}
