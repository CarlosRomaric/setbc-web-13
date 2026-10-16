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
use App\Services\StatsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeightDay().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats créés
 * AUJOURD'HUI sur la/les campagne(s) active(s), restituée en /1000 après cast (int).
 * Périmètre : profils NATIONAUX (admin, dev, panelys, CONSEIL, AUTRES) => tout le
 * pays ; DELEGATION => sa délégation ; autres (coopérative) => tous les
 * utilisateurs de sa coopérative.
 */
class PurchaseWeightDayStatsTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * L'horloge est FIGÉE pour chaque test, à une date volontairement éloignée
     * d'aujourd'hui.
     *
     * Sans cela, un test lancé vers minuit pouvait créer son achat « aujourd'hui »
     * puis voir le service calculer ses bornes une fraction de seconde plus tard,
     * déjà le lendemain : un échec sans aucun défaut dans le code. Figer à une
     * date qui n'est PAS la date réelle prouve en plus que le service lit
     * l'horloge de Laravel (now()) et non celle du système (date()) : s'il lisait
     * date(), il chercherait les achats du vrai jour et n'en trouverait aucun.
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

    public function test_user_cooperative_somme_les_poids_du_jour_de_sa_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achat du jour : 5500 + 4200 = 9700 g.
        $achatJour = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatJour->id, 5500);
        $this->addBag($achatJour->id, 4200);

        // Bruit : achat d'hier (exclu par le filtre du jour).
        $achatHier = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => Carbon::yesterday()]);
        $this->addBag($achatHier->id, 3000);

        // Bruit : achat du jour d'une autre coop (exclu).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutre->id, 2000);

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (int) 9700 / 1000 = 9.7.
        $this->assertEquals(9.7, $data['result']);
    }

    public function test_admin_somme_les_poids_du_jour_global(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achat du jour : 6000 + 1000 = 7000 g.
        $achatJour = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatJour->id, 6000);
        $this->addBag($achatJour->id, 1000);

        // Bruit : achat d'hier (exclu).
        $achatHier = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => Carbon::yesterday()]);
        $this->addBag($achatHier->id, 5000);

        $this->actingAs($this->adminUser());
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (int) 7000 / 1000 = 7.0.
        $this->assertEquals(7.0, $data['result']);
    }

    /**
     * Les bornes du jour sont un intervalle [aujourd'hui 00:00, demain 00:00).
     *
     * Le tout premier instant du jour et sa dernière seconde sont comptés ; la
     * dernière seconde de la veille et le premier instant du lendemain ne le sont
     * pas. Ce test n'est possible que parce que l'horloge est figée (setUp).
     */
    public function test_les_bornes_du_jour_sont_exactes(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        $achats = [
            // [instant de l'achat, poids en grammes]
            [now()->startOfDay(), 1000],                    // compté
            [now()->endOfDay()->startOfSecond(), 2000],     // compté (23:59:59)
            [now()->startOfDay()->subSecond(), 40000],      // veille : exclu
            [now()->addDay()->startOfDay(), 80000],         // lendemain : exclu
        ];

        foreach ($achats as [$instant, $poids]) {
            $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create(['created_at' => $instant]);
            $this->addBag($achat->id, $poids);
        }

        $this->actingAs($this->adminUser());
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (1000 + 2000) / 1000 = 3.0 : ni la veille, ni le lendemain.
        $this->assertEquals(3.0, $data['result']);
    }

    /**
     * DELEGATION : tous les achats du jour des coopératives de SA délégation,
     * quel que soit le type d'acheteur. Une coopérative d'une autre délégation
     * reste dehors.
     */
    public function test_delegation_somme_les_poids_du_jour_de_sa_delegation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create();

        // Deux coopératives de la délégation : 2500 + 1500 = 4000 g.
        foreach ([2500, 1500] as $weight) {
            $coop = Agribusiness::factory()->forDelegation($delegation)->create();
            $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);
            $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
            $this->addBag($achat->id, $weight);
        }

        // Bruit : coopérative d'une AUTRE délégation (exclue).
        $autreCoop = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutre->id, 8000);

        $this->actingAs(User::factory()->create([
            'type' => 'DELEGATION',
            'agribusiness_id' => null,
            'delegation_id' => $delegation->id,
        ]));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

        // (int) 4000 / 1000 = 4.0.
        $this->assertEquals(4.0, $data['result']);
    }

    /**
     * CONSEIL et AUTRES sont des profils NATIONAUX, sans coopérative : ils voient
     * le poids du jour de tout le pays.
     *
     * 🐞 Avant, ils tombaient dans la branche « coopérative » qui lisait
     * `$user->agribusiness->id` sur null : erreur 500, carte en chargement sans
     * fin. Les achats sont semés sur DEUX coopératives : si le périmètre retombait
     * sur une seule, le test lirait 5.0 au lieu de 8.0.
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
            $this->actingAs(User::factory()->create(['type' => $type, 'agribusiness_id' => null]));

            $data = (new StatsController())->calculateTotalPurchaseWeightDay()->getData(true);

            // (int) 8000 / 1000 = 8.0, les deux coopératives confondues.
            $this->assertEquals(8.0, $data['result'], "Périmètre incorrect pour le profil $type");
        }
    }

    /**
     * Pour un profil NATIONAL, la requête ne joint PAS « users » : aucun filtre de
     * périmètre ne s'y applique, la jointure ne serait qu'un coût sur le plus gros
     * agrégat du tableau de bord. Si quelqu'un la remet d'office, ce test casse.
     */
    public function test_profil_national_ne_joint_pas_la_table_users(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        Year::factory()->current()->forSpeculation($cacao)->create();

        $conseil = User::factory()->create(['type' => 'CONSEIL', 'agribusiness_id' => null]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        (new StatsService())->totalPurchaseWeightDayTons($conseil, 'tout');
        $requetes = DB::getQueryLog();
        DB::disableQueryLog();

        // La dernière requête est le SUM sur purchase_items.
        $somme = end($requetes)['query'];
        $this->assertStringContainsString('purchase_items', $somme);
        $this->assertDoesNotMatchRegularExpression('/join\s+[`"\[]?users/i', $somme);
    }

    /**
     * Le profil n'est examiné qu'UNE fois par carte.
     *
     * Chaque test de rôle (isAdmin, isDeveloper, isPanelysAgent) est une requête
     * sur la table des rôles : savoir si un profil « voit tout le pays » en coûte
     * jusqu'à trois. Les cartes jour et mois faisaient ce test elles-mêmes, puis
     * limiterAuPerimetre() le refaisait — six requêtes au lieu de trois. Pour un
     * profil DELEGATION (qui passe par les trois tests), on attend donc au plus
     * trois requêtes sur les rôles par carte.
     */
    public function test_les_cartes_jour_et_mois_n_examinent_le_profil_qu_une_fois(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create();
        $user = User::factory()->create([
            'type' => 'DELEGATION',
            'agribusiness_id' => null,
            'delegation_id' => $delegation->id,
        ]);

        foreach (['totalPurchaseWeightDayTons', 'totalPurchaseWeightMonthTons'] as $carte) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            (new StatsService())->{$carte}($user->fresh(), 'tout');
            $requetesSurLesRoles = collect(DB::getQueryLog())
                ->filter(fn ($q) => preg_match('/\broles\b/', $q['query']))
                ->count();
            DB::disableQueryLog();

            $this->assertLessThanOrEqual(3, $requetesSurLesRoles, "Le profil est examiné plusieurs fois par $carte");
        }
    }

    /**
     * Garde-fou de PERFORMANCE : le nombre de requêtes ne dépend plus du nombre
     * d'achats du jour, et cela pour CHAQUE branche de périmètre.
     *
     * L'ancienne version lançait une requête PAR ACHAT pour lire ses sacs (« N+1 »),
     * et les branches DELEGATION et coopérative bouclaient en plus sur chaque
     * coopérative et chaque utilisateur. Avec 15 achats, plus de 15 requêtes ; un
     * jour de pleine campagne, des milliers. On compare donc 1 achat et 15 achats,
     * profil par profil : le nombre de requêtes doit être identique. Si quelqu'un
     * réintroduit une boucle PHP dans n'importe quelle branche, ce test casse.
     */
    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_d_achats(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        // Une coopérative rattachée à une délégation : les trois profils voient
        // les mêmes achats, chacun par sa propre branche de périmètre.
        $delegation = Delegation::factory()->create();
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        $profils = [
            'admin' => $this->adminUser(),
            'DELEGATION' => User::factory()->create([
                'type' => 'DELEGATION',
                'agribusiness_id' => null,
                'delegation_id' => $delegation->id,
            ]),
            'coopérative' => User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']),
        ];

        $compterLesRequetes = function (User $user): int {
            // fresh() et non refresh() : refresh() recharge, HORS comptage, les
            // relations déjà chargées au passage précédent ; le second passage
            // compterait alors moins de requêtes que le premier pour une raison
            // qui n'a rien à voir avec le nombre d'achats.
            $user = $user->fresh();
            DB::flushQueryLog();
            DB::enableQueryLog();
            (new StatsService())->totalPurchaseWeightDayTons($user, 'tout');
            $nombre = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $nombre;
        };

        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 1000);
        $avecUnAchat = array_map($compterLesRequetes, $profils);

        for ($i = 0; $i < 14; $i++) {
            $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
            $this->addBag($achat->id, 1000);
        }
        $avecQuinzeAchats = array_map($compterLesRequetes, $profils);

        foreach ($profils as $profil => $user) {
            $this->assertSame(
                $avecUnAchat[$profil],
                $avecQuinzeAchats[$profil],
                "Le nombre de requêtes grandit avec les achats pour le profil $profil"
            );
        }
    }
}
