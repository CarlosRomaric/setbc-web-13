<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Year\PurchaseTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'HISTORIQUE D'UNE CAMPAGNE PASSÉE (Year\PurchaseTable) — CARACTÉRISATION
 * ============================================================================
 *
 * Cet écran est le jumeau de Purchase\PurchaseTable, avec UNE différence qui
 * change tout : il est borné à une campagne PRÉCISE, choisie par la route — en
 * pratique une campagne PASSÉE, qu'on vient consulter après coup.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️⚠️ LE SEUL DANGER QUI COMPTE VRAIMENT : AFFICHER LA MAUVAISE CAMPAGNE
 * ----------------------------------------------------------------------------
 *
 * Se tromper de campagne ne produit AUCUNE erreur. L'écran s'affiche, les
 * chiffres sont plausibles, les totaux s'additionnent — ils décrivent simplement
 * une autre année. C'est le pire des défauts : silencieux, et faux.
 *
 * ⚠️ CE DÉFAUT S'EST DÉJÀ PRODUIT DANS CE DÉPÔT. Une méthode de statistiques
 * filtrait sur « $this->year_id », renseigné par le constructeur avec la campagne
 * EN COURS, alors qu'on lui demandait une campagne passée. Elle a compté la
 * mauvaise année pendant des mois sans que rien ne le signale, et il a fallu un
 * correctif dédié.
 *
 * ----------------------------------------------------------------------------
 *  LES CINQ ENDROITS OÙ LA CAMPAGNE PEUT DÉRAPER DANS CE FICHIER
 * ----------------------------------------------------------------------------
 *
 *  1. query() calcule un « $year_id » à partir de la SPÉCULATION (session), puis
 *     l'écrase aussitôt par « $this->year->id ». Le calcul est donc mort — mais
 *     supprimer la ligne d'écrasement ferait basculer l'écran, en silence, sur
 *     une campagne déduite de la spéculation.
 *  2. Ce calcul mort ne filtre PAS sur « state » : il prendrait la première
 *     campagne venue de la spéculation, pas la campagne en cours.
 *  3. handleAdminWithYearPurchase() remplace la campagne demandée par TOUTES les
 *     campagnes actives quand l'identifiant « vaut 0 ».
 *  4. Chaque méthode « handle… » repose la condition de campagne à sa façon :
 *     tantôt « $year_purchase_id » reçu en paramètre, tantôt « $this->year->id »
 *     lu directement. Deux sources pour une même donnée.
 *  5. handleDelegationType() retombe sur « les campagnes en cours » si
 *     l'identifiant est vide.
 *
 * D'où ce fichier : chaque profil est vérifié sur le fait qu'il voit la campagne
 * DEMANDÉE, et surtout PAS la campagne en cours.
 */
class YearPurchaseTableScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;

    /** La campagne PASSÉE, celle que la route demande. */
    private Year $campagnePassee;

    /**
     * La campagne EN COURS.
     *
     * ⚠️ ELLE EXISTE DANS CHAQUE TEST, ET C'EST TOUT L'INTÉRÊT. Sans elle, un
     * code qui retomberait sur « la campagne active » ne trouverait rien et
     * paraîtrait correct. C'est le leurre qui rend les tests capables d'attraper
     * la confusion.
     */
    private Year $campagneEnCours;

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

        $this->campagnePassee = Year::factory()->past()->forSpeculation($this->cacao)
            ->create(['name' => 'Campagne 2024-2025']);

        $this->campagneEnCours = Year::factory()->current()->forSpeculation($this->cacao)
            ->create(['name' => 'Campagne 2025-2026']);

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->coopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->coopSud = Agribusiness::factory()->forDelegation($this->sud)->create();

        $this->delegueNord = $this->delegue($this->coopNord, $this->nord);
        $this->delegueSud = $this->delegue($this->coopSud, $this->sud);

        // Un achat dans CHAQUE campagne, pour chaque délégation : c'est ce
        // croisement qui rend une confusion de campagne visible.
        $this->achat($this->delegueNord, 'PASSEE-NORD', $this->campagnePassee);
        $this->achat($this->delegueSud, 'PASSEE-SUD', $this->campagnePassee);
        $this->achat($this->delegueNord, 'ENCOURS-NORD', $this->campagneEnCours);
        $this->achat($this->delegueSud, 'ENCOURS-SUD', $this->campagneEnCours);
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

    private function achat(User $auteur, string $reference, Year $campagne): Purchase
    {
        return Purchase::factory()
            ->byUser($auteur)
            ->forYear($campagne)
            ->create(['reference' => $reference]);
    }

    private function utilisateurAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create($attributs);
        $roleModel = Role::firstOrCreate(['name' => $role]);

        DB::table('role_user')->insert([
            'role_id' => $roleModel->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /**
     * Les références vues sur l'écran de la campagne PASSÉE.
     *
     * ⚠️ La campagne est remise au composant comme la route le fait : par la
     * propriété « year ». Ce n'est PAS la session qui la porte.
     */
    private function referencesVues(User $user, array $session = [], array $etat = []): array
    {
        $this->actingAs($user);

        session(array_merge(['speculation_id' => $this->cacao->id], $session));

        $table = new PurchaseTable();
        $table->year = $this->campagnePassee;

        foreach ($etat as $propriete => $valeur) {
            $table->{$propriete} = $valeur;
        }

        return $table->query()->pluck('reference')->all();
    }

    /**
     * Vérifie qu'un profil voit la campagne DEMANDÉE et jamais celle en cours.
     *
     * ⚠️ Les deux assertions comptent autant l'une que l'autre. La première seule
     * laisserait passer un écran qui montre les DEUX campagnes mélangées — un
     * défaut parfaitement invisible à l'œil, et qui double les totaux.
     */
    private function assertVoitLaCampagnePassee(array $vues, string $attendue, string $profil): void
    {
        $this->assertContains($attendue, $vues, "{$profil} ne voit pas l'achat de la campagne demandée.");

        foreach (['ENCOURS-NORD', 'ENCOURS-SUD'] as $enCours) {
            $this->assertNotContains(
                $enCours,
                $vues,
                "{$profil} voit un achat de la campagne EN COURS alors qu'il consulte une campagne passée."
            );
        }
    }

    // ------------------------------------------------------------------------
    // ⚠️ LA CAMPAGNE, PROFIL PAR PROFIL
    // ------------------------------------------------------------------------

    /** Une délégation voit la campagne demandée, pour sa délégation. */
    public function test_une_delegation_voit_la_campagne_demandee(): void
    {
        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($agent);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'DELEGATION');
        $this->assertNotContains('PASSEE-SUD', $vues, 'Une délégation déborde sur une autre délégation.');
    }

    /** Le Conseil voit la campagne demandée, sur tout le pays. */
    public function test_un_conseil_voit_la_campagne_demandee_sur_tout_le_pays(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'CONSEIL');
        $this->assertContains('PASSEE-SUD', $vues, 'Le Conseil est un profil national.');
    }

    /** Un profil coopérative voit la campagne demandée, pour sa coopérative. */
    public function test_un_profil_cooperative_voit_la_campagne_demandee(): void
    {
        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $vues = $this->referencesVues($gerant);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'COOPERATIVE');
        $this->assertNotContains('PASSEE-SUD', $vues);
    }

    /** Un administrateur voit la campagne demandée. */
    public function test_un_administrateur_voit_la_campagne_demandee(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']);

        $vues = $this->referencesVues($admin);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'ADMINISTRATEUR');
    }

    /** Un développeur voit la campagne demandée. */
    public function test_un_developpeur_voit_la_campagne_demandee(): void
    {
        $dev = $this->utilisateurAvecRole('DEVELOPER', ['type' => 'DEVELOPER']);

        $vues = $this->referencesVues($dev);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'DEVELOPER');
    }

    /**
     * ⚠️ CHANGER DE SPÉCULATION NE DOIT PAS CHANGER DE CAMPAGNE.
     *
     * query() calcule un identifiant de campagne à partir de la spéculation posée
     * en session, puis l'écrase par celle de la route. Le calcul est donc mort —
     * mais il est là, et il ne filtre même pas sur « state ». Ce test fige le fait
     * que la spéculation de session n'a aucune prise sur la campagne affichée :
     * si quelqu'un « nettoie » l'écrasement en croyant supprimer un doublon,
     * l'écran bascule sur une autre année sans le moindre signal.
     */
    public function test_la_speculation_de_session_ne_change_pas_la_campagne_affichee(): void
    {
        $cafe = Speculation::factory()->cafe()->create();
        $campagneCafe = Year::factory()->current()->forSpeculation($cafe)->create();
        $this->achat($this->delegueNord, 'CAFE-ENCOURS', $campagneCafe);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        foreach ([$this->cacao->id, $cafe->id, 'tout'] as $speculation) {
            $vues = $this->referencesVues($conseil, ['speculation_id' => $speculation]);

            $this->assertContains('PASSEE-NORD', $vues, "La spéculation « {$speculation} » a fait perdre la campagne demandée.");
            $this->assertNotContains('CAFE-ENCOURS', $vues);
            $this->assertNotContains('ENCOURS-NORD', $vues);
        }
    }

    // ------------------------------------------------------------------------
    // LES FILTRES DE L'ÉCRAN
    // ------------------------------------------------------------------------

    /**
     * 🔐 LA RECHERCHE NE DOIT PERCER NI LE CLOISONNEMENT NI LA CAMPAGNE.
     *
     * Le bloc de recherche empile des « orWhere ». Sorti de son groupe, le premier
     * annule tout ce qui précède — le périmètre, mais AUSSI la campagne. On
     * vérifie donc les deux : chercher un achat d'une autre délégation, et un
     * achat de la campagne en cours.
     */
    public function test_la_recherche_ne_perce_ni_le_cloisonnement_ni_la_campagne(): void
    {
        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $this->assertNotContains(
            'PASSEE-SUD',
            $this->referencesVues($agent, [], ['searchText' => 'PASSEE-SUD']),
            'La recherche a fait sortir un achat hors du périmètre de la délégation.'
        );

        $this->assertNotContains(
            'ENCOURS-NORD',
            $this->referencesVues($agent, [], ['searchText' => 'ENCOURS-NORD']),
            'La recherche a fait sortir un achat de la campagne EN COURS.'
        );
    }

    /** Le filtre « type d'achat » ne fait pas perdre la campagne. */
    public function test_le_filtre_type_d_achat_conserve_la_campagne(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil, [], ['selectedTypePurchase' => 'VENTE DIRECTE']);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'CONSEIL (filtre vente directe)');
    }

    /** Les filtres avancés ne font pas perdre la campagne. */
    public function test_les_filtres_avances_conservent_la_campagne(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil, [], [
            'advancedFilters' => ['reference' => 'PASSEE'],
        ]);

        $this->assertVoitLaCampagnePassee($vues, 'PASSEE-NORD', 'CONSEIL (filtres avancés)');
    }

    // ------------------------------------------------------------------------
    // ⚠️ L'EFFET DE BORD SUR LA SESSION
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  🐞 AFFICHER UNE LISTE NE DOIT RIEN ÉCRIRE DANS LA SESSION.
     * ============================================================================
     *
     * La première ligne de query() était :
     *
     *     session()->put('agribusiness_id', auth()->user()->agribusiness_id);
     *
     * Autrement dit, AFFICHER une liste REMPLAÇAIT la coopérative consultée par
     * celle du compte connecté — donc par null pour un administrateur, qui n'en a
     * pas. Or c'est cette même valeur de session que d'autres écrans, et
     * l'extraction, relisent pour se borner.
     *
     * Conséquence concrète : ouvrir cet écran élargissait silencieusement le
     * périmètre du fichier qu'on lançait juste après.
     *
     * ⚠️ La leçon dépasse ce fichier : une méthode de LECTURE, appelée plusieurs
     * fois par rendu, ne doit jamais modifier l'état partagé de l'application. Ce
     * test garde la porte fermée.
     */
    public function test_afficher_l_ecran_ne_touche_pas_a_la_cooperative_en_session(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']);

        $this->actingAs($admin);
        session([
            'speculation_id' => $this->cacao->id,
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $table = new PurchaseTable();
        $table->year = $this->campagnePassee;
        $table->query();

        $this->assertSame(
            (string) $this->coopNord->id,
            (string) session()->get('agribusiness_id'),
            "Afficher la liste a modifié la coopérative consultée en session."
        );
    }

    /**
     * ⚠️ UN ADMINISTRATEUR PEUT OUVRIR CET ÉCRAN — CE N'ÉTAIT PAS LE CAS.
     *
     * query() faisait « auth()->user()->agribusiness->id » sans garde. Un compte
     * ADMIN, DEVELOPER ou PANELYS n'ayant aucune coopérative rattachée, l'appel
     * levait « Attempt to read property id on null » : une erreur 500, pas un
     * message. L'écran leur était donc purement et simplement inaccessible.
     *
     * Ce test ne vérifie pas un contenu, il vérifie que la page NE PLANTE PAS.
     * C'est modeste, et c'est exactement ce qui manquait.
     */
    public function test_un_profil_sans_cooperative_peut_ouvrir_l_ecran(): void
    {
        foreach (['ADMINISTRATEUR', 'DEVELOPER', 'PANELYS'] as $role) {
            $user = $this->utilisateurAvecRole($role, ['type' => $role === 'ADMINISTRATEUR' ? 'ADMIN' : $role]);

            $vues = $this->referencesVues($user);

            $this->assertIsArray($vues, "Le profil {$role} ne peut pas ouvrir l'écran.");
        }
    }
}
