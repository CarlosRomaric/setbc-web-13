<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  QUI EXPORTE QUELS ACHATS
 * ============================================================================
 *
 * L'extraction des achats est un fichier ENVOYÉ PAR MAIL. Une fois parti, il ne
 * se rattrape pas : c'est la raison pour laquelle son périmètre mérite des tests
 * à lui, séparés de ceux de l'écran.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE DÉFAUT QUE CE FICHIER EXISTE POUR EMPÊCHER DE REVENIR
 * ----------------------------------------------------------------------------
 *
 * L'ancien service calculait son périmètre en lisant la SESSION :
 *
 *     $agribusiness_id = session()->get('agribusiness_id');
 *
 * Or l'export s'exécute dans un WORKER DE QUEUE, où il n'y a pas de session. La
 * valeur y était donc TOUJOURS nulle — et comme la liste d'identifiants qui en
 * découlait ressortait vide, le filtre était purement et simplement ABANDONNÉ :
 *
 *     if (empty($values)) { return $query; }   // aucune restriction
 *
 * Une restriction qui disparaît quand elle échoue est le pire des deux mondes :
 * l'export renvoyait PLUS de lignes que le compte n'en voit à l'écran, sans la
 * moindre erreur, sans la moindre trace.
 *
 * ⚠️ AUCUN TEST DE CE FICHIER NE POSE DE SESSION. C'est délibéré : ils
 * reproduisent les conditions réelles du worker. Un service qui se remettrait à
 * lire la session les ferait échouer immédiatement.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE
 * ----------------------------------------------------------------------------
 *
 * **Le fichier contient exactement ce que l'écran montre**, borné en plus par la
 * période demandée. Tout ce dont le périmètre dépend est REMIS au service par
 * l'appelant ; il ne va rien chercher tout seul.
 */
class PurchaseExportScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagne;

    private Delegation $nord;
    private Delegation $sud;

    private Agribusiness $coopNord;
    private Agribusiness $coopSud;

    private User $delegueNord;
    private User $delegueSud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->coopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->coopSud = Agribusiness::factory()->forDelegation($this->sud)->create();

        $this->delegueNord = $this->delegue($this->coopNord, $this->nord);
        $this->delegueSud = $this->delegue($this->coopSud, $this->sud);

        $this->achat($this->delegueNord, 'EXP-NORD-1');
        $this->achat($this->delegueSud, 'EXP-SUD-1');
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function delegue(Agribusiness $coop, Delegation $delegation): User
    {
        return User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
            'delegation_id' => $delegation->id,
        ]);
    }

    private function achat(User $delegue, string $reference, array $attributs = []): Purchase
    {
        return Purchase::factory()
            ->byUser($delegue)
            ->forYear($this->campagne)
            ->create(array_merge(['reference' => $reference], $attributs));
    }

    /**
     * Les références que le service exporterait.
     *
     * On interroge la REQUÊTE, sans écrire de fichier ni envoyer de mail : ce
     * qu'on vérifie ici, c'est le périmètre, pas la plomberie.
     */
    private function referencesExportees(User $user, array $criteres = []): array
    {
        $service = new PurchaseExportService(array_merge([
            'userId' => $user->id,
            'speculation_id' => $this->cacao->id,
        ], $criteres));

        return $service->query()->pluck('reference')->all();
    }

    // ------------------------------------------------------------------------
    // 🔐 LE PÉRIMÈTRE PAR PROFIL — IL DOIT SUIVRE CELUI DE L'ÉCRAN
    // ------------------------------------------------------------------------

    /** Une délégation n'exporte que les achats de sa délégation. */
    public function test_une_delegation_n_exporte_que_sa_delegation(): void
    {
        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $exportees = $this->referencesExportees($agent);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertNotContains('EXP-SUD-1', $exportees);
    }

    /**
     * ⚠️ LE CONSEIL DU CAFÉ-CACAO EXPORTE TOUT LE PAYS.
     *
     * Profil NATIONAL, à ne pas confondre avec DELEGATION, qui est régional. La
     * confusion inverse a déjà été commise sur l'export des coopératives, où elle
     * avait réduit le fichier du Conseil à presque rien.
     */
    public function test_un_conseil_exporte_toutes_les_delegations(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL', 'delegation_id' => $this->nord->id]);

        $exportees = $this->referencesExportees($conseil);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertContains('EXP-SUD-1', $exportees);
    }

    /**
     * ⚠️ LE TEST CENTRAL : LA COOPÉRATIVE CHOISIE À L'ÉCRAN BORNE LE FICHIER.
     *
     * C'est exactement ce que l'ancien service ne faisait pas. Il recevait bien
     * cet identifiant — l'écran le lui transmettait — mais ne le lisait jamais,
     * préférant une session qui, dans un worker, est vide. Le Conseil recevait
     * alors le pays entier alors qu'il avait demandé une seule coopérative.
     */
    public function test_la_cooperative_choisie_borne_le_fichier(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $exportees = $this->referencesExportees($conseil, ['agribusiness_id' => $this->coopNord->id]);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertNotContains(
            'EXP-SUD-1',
            $exportees,
            "Le fichier déborde la coopérative demandée : le périmètre n'est pas lu depuis les critères transmis."
        );
    }

    /**
     * ⚠️ UN ADMINISTRATEUR EXPORTE TOUT LE PAYS, COMME LE CONSEIL.
     *
     * Les quatre profils nationaux — ADMINISTRATEUR, CONSEIL, DEVELOPER, PANELYS —
     * ont le même périmètre. Le seul profil borné à un territoire est DELEGATION.
     *
     * Ce test existe parce qu'ADMINISTRATEUR faisait exception sans que personne
     * ne l'ait décidé : deux branches lui étaient réservées, et l'une d'elles le
     * bornait aux délégués d'une coopérative nulle — soit à rien du tout.
     */
    public function test_un_administrateur_exporte_toutes_les_delegations(): void
    {
        $admin = User::factory()->create(['type' => 'ADMIN']);

        $role = \App\Models\Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $exportees = $this->referencesExportees($admin);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertContains('EXP-SUD-1', $exportees);
    }

    /** Un profil coopérative n'exporte que sa propre coopérative. */
    public function test_un_profil_cooperative_n_exporte_que_sa_cooperative(): void
    {
        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $exportees = $this->referencesExportees($gerant);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertNotContains('EXP-SUD-1', $exportees);
    }

    // ------------------------------------------------------------------------
    // LES FILTRES DE L'ÉCRAN — LE FICHIER DOIT LES SUIVRE
    // ------------------------------------------------------------------------

    /**
     * Le type d'achat sélectionné à l'écran s'applique au fichier.
     *
     * Lui aussi était transmis par le composant (clé « purchase_type ») et
     * ignoré par l'ancien service.
     */
    public function test_le_type_d_achat_choisi_s_applique_au_fichier(): void
    {
        $enDepot = $this->achat($this->delegueNord, 'EXP-DEPOT');

        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(),
            'agribusiness_id' => $this->coopNord->id,
            'farmer_id' => $enDepot->farmer_id,
            'purchase_id' => $enDepot->id,
            'due_date' => now()->addDays(30)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $exportees = $this->referencesExportees($conseil, ['purchase_type' => 'VENTE DIRECTE']);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertNotContains('EXP-DEPOT', $exportees);
    }

    /** La recherche saisie à l'écran s'applique au fichier. */
    public function test_la_recherche_s_applique_au_fichier(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $exportees = $this->referencesExportees($conseil, ['search' => 'EXP-NORD']);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertNotContains('EXP-SUD-1', $exportees);
    }

    /**
     * 🔐 … ET LA RECHERCHE NE PERCE PAS LE CLOISONNEMENT.
     *
     * Même garde que sur l'écran : les « orWhere » de la recherche doivent rester
     * enfermés dans un groupe, sans quoi le premier d'entre eux annule la
     * restriction de périmètre posée plus haut.
     */
    public function test_la_recherche_ne_perce_pas_le_cloisonnement_du_fichier(): void
    {
        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $exportees = $this->referencesExportees($agent, ['search' => 'EXP-SUD-1']);

        $this->assertNotContains('EXP-SUD-1', $exportees);
    }

    /** Les filtres avancés de l'écran s'appliquent au fichier. */
    public function test_les_filtres_avances_s_appliquent_au_fichier(): void
    {
        $this->achat($this->delegueNord, 'EXP-PAYE', ['status' => 'PAYE']);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $exportees = $this->referencesExportees($conseil, [
            'advanced_filters' => ['type_achat' => 'PAIEMENT EFFECTUÉ'],
        ]);

        $this->assertContains('EXP-PAYE', $exportees);
        $this->assertNotContains('EXP-NORD-1', $exportees);
    }

    // ------------------------------------------------------------------------
    // LA PÉRIODE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE FICHIER NE CONTIENT QUE LES ACHATS SAISIS PAR UN DÉLÉGUÉ.
     *
     * Même règle que l'écran, et c'est bien l'intérêt de la partager : un achat
     * enregistré par un compte de gestion (COOPERATIVE, MAGASINIER, ADG…) existe
     * en base mais n'est pas une vente bord champ. S'il apparaissait dans le
     * fichier sans être à l'écran, les rapprochements deviendraient impossibles.
     */
    public function test_le_fichier_ne_contient_que_les_achats_des_delegues(): void
    {
        $gestionnaire = User::factory()->create([
            'type' => 'MAGASINIER',
            'agribusiness_id' => $this->coopNord->id,
        ]);
        $this->achat($gestionnaire, 'EXP-GESTION');

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $exportees = $this->referencesExportees($conseil);

        $this->assertContains('EXP-NORD-1', $exportees);
        $this->assertNotContains('EXP-GESTION', $exportees);
    }

    /**
     * ⚠️ UN ACHETEUR EXPORTE LES ACHATS DE SES PISTEURS.
     *
     * Acheteurs et coopératives partagent la table « agribusinesses » et ne se
     * distinguent que par la première lettre de leur référence — « A… » contre
     * « S… ». Le type d'agent retenu suit l'organisation regardée : pisteurs chez
     * un acheteur, délégués chez une coopérative.
     */
    public function test_un_acheteur_exporte_les_achats_de_ses_pisteurs(): void
    {
        $acheteur = Agribusiness::factory()->forDelegation($this->nord)->create([
            'reference' => 'A9001',
        ]);

        $pisteur = User::factory()->create([
            'type' => 'PISTEUR',
            'agribusiness_id' => $acheteur->id,
        ]);
        $this->achat($pisteur, 'EXP-PISTEUR');

        $gerant = User::factory()->create([
            'type' => 'ACHETEUR',
            'agribusiness_id' => $acheteur->id,
        ]);

        $exportees = $this->referencesExportees($gerant);

        $this->assertContains('EXP-PISTEUR', $exportees);
        $this->assertNotContains('EXP-NORD-1', $exportees, "Un acheteur n'exporte pas les achats d'une coopérative.");
    }

    /** Les bornes de date restreignent le fichier. */
    public function test_la_periode_borne_le_fichier(): void
    {
        $this->achat($this->delegueNord, 'EXP-ANCIEN', ['created_at' => '2020-01-15 10:00:00']);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $exportees = $this->referencesExportees($conseil, [
            'start_date' => '2020-01-01',
            'end_date' => '2020-01-31',
        ]);

        $this->assertContains('EXP-ANCIEN', $exportees);
        $this->assertNotContains('EXP-NORD-1', $exportees);
    }

    /**
     * ⚠️ UN TRI UNIQUE EST OBLIGATOIRE, ET CE N'EST PAS COSMÉTIQUE.
     *
     * L'export parcourt la requête par paquets, et la pagination se fait par
     * DÉCALAGE. Si deux achats partagent la même date de création — ce que les
     * saisies en masse produisent constamment — la base est libre de les rendre
     * dans un ordre différent d'un paquet à l'autre : une ligne est alors SAUTÉE
     * et une autre DUPLIQUÉE, dans un fichier d'apparence parfaitement normale.
     *
     * L'identifiant sert de départage. Ce test vérifie qu'aucune référence ne
     * manque ni ne se répète quand toutes les dates sont identiques.
     */
    public function test_aucune_ligne_n_est_perdue_quand_les_dates_sont_identiques(): void
    {
        $memeInstant = '2026-02-02 09:00:00';

        for ($i = 1; $i <= 40; $i++) {
            $this->achat($this->delegueNord, 'EXP-LOT-' . $i, ['created_at' => $memeInstant]);
        }

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $service = new PurchaseExportService([
            'userId' => $conseil->id,
            'speculation_id' => $this->cacao->id,
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
        ]);

        $references = [];
        foreach ($service->query()->lazy(7) as $achat) {
            $references[] = $achat->reference;
        }

        $this->assertCount(40, $references, 'Des lignes ont été perdues ou dupliquées à la pagination.');
        $this->assertCount(40, array_unique($references), 'Des références apparaissent en double.');
    }
}
