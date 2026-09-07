<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\ChargementItem;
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
 * Test de caractérisation de StatsController::calculateTotalnumberBags().
 *
 * Règles figées :
 *  - un « sac » = un code distinct de purchase_items (COUNT DISTINCT code) ;
 *  - branche ADMIN COOPÉRATIVE (admin coop, superviseur, ADG) : sacs restants =
 *    codes distincts de la coop sur la CAMPAGNE EN COURS, MOINS le nombre de
 *    chargement_items rattachés à des chargements « Terminé » de la même campagne,
 *    borné à 0 (jamais négatif). Les deux termes se soustraient : ils portent donc
 *    sur exactement le même périmètre de campagnes ;
 *  - branche « coopérative consultée » (session agribusiness_id, profil non-admin) :
 *    COUNT DISTINCT des codes de la coop sur la CAMPAGNE EN COURS. Attention, ce
 *    périmètre-là est un BRUT (acheté), là où la branche coopérative rend un SOLDE
 *    (acheté − chargé) : même card, deux définitions selon qui regarde ;
 *  - filtre spéculation piloté par session('speculation_id') : 'tout' = pas de filtre.
 */
class BagsCountStatsTest extends TestCase
{
    use DatabaseTransactions;

    /** Crée un admin coopérative (rôle « ADMIN. COOPERATIVE ») rattaché à la coop. */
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

    /** Ajoute un sac (purchase_item) via insert brut pour éviter l'observer. */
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

    public function test_admin_coop_sacs_restants_est_codes_distincts_moins_chargements_termines(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 5 codes distincts achetés par la coop.
        $purchase = Purchase::factory()->byUser($delegue)->forYear($year)->create();
        foreach (['S1', 'S2', 'S3', 'S4', 'S5'] as $code) {
            $this->addBag($purchase->id, $code);
        }

        // Chargement « Terminé » : 2 items => 2 sacs chargés (déduits).
        $done = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $year->id,
            'speculation_id' => $cacao->id, 'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $done->id, 'weight' => 60]);
        ChargementItem::create(['chargement_id' => $done->id, 'weight' => 60]);

        // Chargement « En attente » : 3 items, exclus (statut != Terminé).
        $pending = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $year->id,
            'speculation_id' => $cacao->id, 'status' => 'En attente',
        ]);
        ChargementItem::create(['chargement_id' => $pending->id, 'weight' => 60]);
        ChargementItem::create(['chargement_id' => $pending->id, 'weight' => 60]);
        ChargementItem::create(['chargement_id' => $pending->id, 'weight' => 60]);

        $this->actingAs($admin);
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalnumberBags(request())->getData(true);

        // 5 codes - 2 chargés (Terminé) = 3.
        $this->assertEquals(3, $data['result']);
    }

    /**
     * Une campagne clôturée ne pèse sur aucun des deux termes.
     *
     * Volumes volontairement disproportionnés : s'ils fuyaient côté achats le
     * compteur exploserait, s'ils fuyaient côté chargements il tomberait à 0 par
     * l'écrêtage. Les deux cassent l'assertion.
     */
    public function test_une_campagne_passee_n_entre_dans_aucun_des_deux_termes(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $enCours = Year::factory()->current()->forSpeculation($cacao)->create();
        $passee = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Campagne en cours : 5 sacs, 2 chargés => 3 attendus.
        $achat = Purchase::factory()->byUser($delegue)->forYear($enCours)->create();
        foreach (['S1', 'S2', 'S3', 'S4', 'S5'] as $code) {
            $this->addBag($achat->id, $code);
        }
        $charge = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $enCours->id,
            'speculation_id' => $cacao->id, 'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $charge->id, 'weight' => 60]);
        ChargementItem::create(['chargement_id' => $charge->id, 'weight' => 60]);

        // Campagne clôturée : beaucoup de sacs et beaucoup de chargements, tous ignorés.
        $vieilAchat = Purchase::factory()->byUser($delegue)->forYear($passee)->create();
        foreach (range(1, 40) as $i) {
            $this->addBag($vieilAchat->id, 'VIEUX-' . $i);
        }
        $vieuxChargement = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $passee->id,
            'speculation_id' => $cacao->id, 'status' => 'Terminé',
        ]);
        foreach (range(1, 30) as $i) {
            ChargementItem::create(['chargement_id' => $vieuxChargement->id, 'weight' => 60]);
        }

        $this->actingAs($admin);
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalnumberBags(request())->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    /**
     * Le compteur suit le sélecteur de produit, sur les deux termes.
     *
     * Le café a plus de sacs que le cacao : une fuite du filtre se verrait
     * immédiatement dans le total.
     */
    public function test_admin_coop_le_compteur_suit_le_filtre_speculation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $anneeCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $anneeCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Cacao : 5 sacs, 2 chargés => 3.
        $achatCacao = Purchase::factory()->byUser($delegue)->forYear($anneeCacao)->create();
        foreach (['C1', 'C2', 'C3', 'C4', 'C5'] as $code) {
            $this->addBag($achatCacao->id, $code);
        }
        $chargeCacao = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $anneeCacao->id,
            'speculation_id' => $cacao->id, 'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $chargeCacao->id, 'weight' => 60]);
        ChargementItem::create(['chargement_id' => $chargeCacao->id, 'weight' => 60]);

        // Café : 8 sacs, 1 chargé => 7.
        $achatCafe = Purchase::factory()->byUser($delegue)->forYear($anneeCafe)->create();
        foreach (range(1, 8) as $i) {
            $this->addBag($achatCafe->id, 'F' . $i);
        }
        $chargeCafe = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $anneeCafe->id,
            'speculation_id' => $cafe->id, 'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $chargeCafe->id, 'weight' => 60]);

        $this->actingAs($admin);

        session(['speculation_id' => $cacao->id]);
        $this->assertEquals(3, (new StatsController())->calculateTotalnumberBags(request())->getData(true)['result']);

        session(['speculation_id' => $cafe->id]);
        $this->assertEquals(7, (new StatsController())->calculateTotalnumberBags(request())->getData(true)['result']);

        // « TOUT » cumule les deux produits : (5 + 8) - (2 + 1) = 10.
        session(['speculation_id' => 'tout']);
        $this->assertEquals(10, (new StatsController())->calculateTotalnumberBags(request())->getData(true)['result']);
    }

    public function test_admin_coop_sacs_restants_ne_devient_jamais_negatif(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $admin = $this->adminOf($coop);
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 2 codes distincts...
        $purchase = Purchase::factory()->byUser($delegue)->forYear($year)->create();
        $this->addBag($purchase->id, 'S1');
        $this->addBag($purchase->id, 'S2');

        // ...mais 5 items chargés « Terminé » => 2 - 5 = -3, borné à 0.
        $done = Chargement::create([
            'user_id' => $delegue->id, 'year_id' => $year->id,
            'speculation_id' => $cacao->id, 'status' => 'Terminé',
        ]);
        foreach (range(1, 5) as $i) {
            ChargementItem::create(['chargement_id' => $done->id, 'weight' => 60]);
        }

        $this->actingAs($admin);
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalnumberBags(request())->getData(true);

        $this->assertEquals(0, $data['result']);
    }

    /**
     * Une campagne clôturée n'entre pas non plus dans le compteur d'un profil
     * qui consulte la fiche d'une coopérative (CONSEIL, DELEGATION).
     */
    public function test_coop_consultee_ignore_les_campagnes_passees(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $enCours = Year::factory()->current()->forSpeculation($cacao)->create();
        $passee = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 sacs sur la campagne en cours...
        $achat = Purchase::factory()->byUser($delegue)->forYear($enCours)->create();
        foreach (['S1', 'S2', 'S3'] as $code) {
            $this->addBag($achat->id, $code);
        }
        // ...et 25 sur une campagne clôturée, qui ne doivent pas compter.
        $vieilAchat = Purchase::factory()->byUser($delegue)->forYear($passee)->create();
        foreach (range(1, 25) as $i) {
            $this->addBag($vieilAchat->id, 'VIEUX-' . $i);
        }

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBags(request())->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    public function test_coop_consultee_compte_les_codes_distincts_filtres_par_speculation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $yearCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $yearCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 codes cacao...
        $achatCacao = Purchase::factory()->byUser($delegue)->forYear($yearCacao)->create();
        foreach (['C1', 'C2', 'C3'] as $code) {
            $this->addBag($achatCacao->id, $code);
        }
        // ...et 2 codes café (exclus quand la spéculation sélectionnée est le cacao).
        $achatCafe = Purchase::factory()->byUser($delegue)->forYear($yearCafe)->create();
        foreach (['F1', 'F2'] as $code) {
            $this->addBag($achatCafe->id, $code);
        }

        // Profil non-admin qui consulte une coopérative précise (session).
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalnumberBags(request())->getData(true);

        // Seuls les 3 codes cacao comptent.
        $this->assertEquals(3, $data['result']);
    }
}
