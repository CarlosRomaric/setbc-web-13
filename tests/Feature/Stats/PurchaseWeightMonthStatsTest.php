<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeightMonth().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats du MOIS
 * courant (YEAR/MONTH de created_at) sur la/les campagne(s) active(s), en tonnes
 * arrondies à 3 décimales (/1000).
 *
 * Périmètres :
 *  - ADMIN / DEVELOPER / PANELYS, ainsi que les profils NATIONAUX CONSEIL et AUTRES :
 *    tout le pays ;
 *  - DELEGATION : sa délégation ;
 *  - profils COOPÉRATIVE (admin coop, ADG, superviseur) : branche `else`, qui exécute
 *    la requête sans affecter son résultat → renvoie 0. Ce chemin n'est PAS exposé,
 *    le dashboard leur masque la card « Total acheté du mois » (cf.
 *    backend/dashboard/index.blade.php, condition en tête de section).
 *
 * CONSEIL et AUTRES tombaient auparavant dans ce `else` alors que la card leur EST
 * affichée : ils lisaient 0 en permanence. D'où le test dédié ci-dessous.
 */
class PurchaseWeightMonthStatsTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * L'horloge est FIGÉE pour chaque test, à une date volontairement éloignée
     * d'aujourd'hui (même raison que PurchaseWeightDayStatsTest) : plus d'échec
     * au passage d'un mois à l'autre, et la preuve que le service lit now() et
     * non date().
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-03-15 10:00:00'));
    }

    private function addBag(string $purchaseId, float $weight): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchaseId,
            'code' => (string) Str::uuid(),
            'weight' => $weight,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create(['type' => 'ADMIN']);
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_admin_somme_les_poids_du_mois_courant(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achats du mois courant : 6000 + 1000 = 7000 g.
        $achatMois = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatMois->id, 6000);
        $this->addBag($achatMois->id, 1000);

        // Bruit : achat d'un autre mois/année (exclu par les bornes du mois).
        $achatVieux = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => Carbon::create(2020, 1, 15)]);
        $this->addBag($achatVieux->id, 9999);

        $this->actingAs($this->adminUser());
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

        // round(7000 / 1000, 3) = 7.0.
        $this->assertEquals(7.0, $data['result']);
    }

    /**
     * CONSEIL et AUTRES voient la card et doivent lire le total national, comme ADMIN.
     *
     * On sème les achats du mois sur DEUX coopératives distinctes : si le périmètre
     * retombait sur une seule coopérative, le test verrait 5000 au lieu de 8000.
     */
    public function test_conseil_et_autres_ont_le_perimetre_global(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        foreach ([5000, 3000] as $weight) {
            $coop = Agribusiness::factory()->create();
            $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);
            $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
            $this->addBag($achat->id, $weight);
        }

        session(['speculation_id' => 'tout']);

        foreach (['CONSEIL', 'AUTRES'] as $type) {
            // Profil national : aucune coopérative de rattachement, comme en production.
            $this->actingAs(User::factory()->create(['type' => $type, 'agribusiness_id' => null]));

            $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

            // (5000 + 3000) / 1000 = 8.0 tonnes, les deux coopératives confondues.
            $this->assertEquals(8.0, $data['result'], "Périmètre incorrect pour le profil $type");
        }
    }

    /**
     * Les bornes du mois sont un intervalle [1er du mois 00:00, 1er du mois suivant).
     *
     * Elles ont remplacé « YEAR(created_at) = ? AND MONTH(created_at) = ? », qui
     * empêchait la base d'utiliser l'index sur created_at. Ce test vérifie que le
     * nouveau découpage tombe EXACTEMENT au même endroit : le tout premier instant
     * du mois est compté, la dernière seconde du mois précédent ne l'est pas.
     */
    public function test_les_bornes_du_mois_sont_exactes(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Premier instant du mois : compté.
        $achatPremierInstant = Purchase::factory()->byUser($delegue)->forYear($current)
            ->create(['created_at' => now()->startOfMonth()]);
        $this->addBag($achatPremierInstant->id, 4000);

        // Dernière seconde du mois précédent : exclue.
        $achatVeille = Purchase::factory()->byUser($delegue)->forYear($current)
            ->create(['created_at' => now()->startOfMonth()->subSecond()]);
        $this->addBag($achatVeille->id, 9000);

        $this->actingAs($this->adminUser());
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

        // 4000 / 1000 = 4.0 tonnes ; les 9000 g de la veille restent dehors.
        $this->assertEquals(4.0, $data['result']);
    }

    /**
     * DELEGATION : les achats du mois de SA délégation, et SEULEMENT ceux des
     * DÉLÉGUÉS.
     *
     * La carte est passée par limiterAuPerimetre() ; ce test fige les deux règles
     * que la réécriture ne devait pas perdre :
     *  - une coopérative d'une autre délégation reste dehors ;
     *  - un achat saisi par un compte qui n'est pas « delegue » reste dehors
     *    (décision métier conservée, contrairement à « Poids du jour »).
     */
    public function test_delegation_ne_compte_que_les_delegues_de_sa_delegation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create();
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();

        // Achat d'un délégué de la délégation : compté (6000 g).
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 6000);

        // Achat d'un compte NON délégué de la même coopérative : exclu.
        $autreCompte = User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']);
        $achatAutreCompte = Purchase::factory()->byUser($autreCompte)->forYear($current)->create();
        $this->addBag($achatAutreCompte->id, 2000);

        // Achat d'un délégué d'une AUTRE délégation : exclu.
        $autreCoop = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutreDelegation = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutreDelegation->id, 9000);

        $this->actingAs(User::factory()->create([
            'type' => 'DELEGATION',
            'agribusiness_id' => null,
            'delegation_id' => $delegation->id,
        ]));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

        // 6000 / 1000 = 6.0 tonnes : ni les 2000 g du non-délégué, ni les 9000 g
        // de l'autre délégation.
        $this->assertEquals(6.0, $data['result']);
    }

    public function test_branche_cooperative_renvoie_zero_chemin_non_expose(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Des achats bien réels du mois courant...
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 5000);

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightMonth()->getData(true);

        // La branche coopérative n'affecte pas le résultat => 0 (chemin non exposé au dashboard).
        $this->assertEquals(0, $data['result']);
    }
}
