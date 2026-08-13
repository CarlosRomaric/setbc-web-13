<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\PurchaseTable;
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
 *  L'HISTORIQUE DES ACHATS (PurchaseTable) — CARACTÉRISATION
 * ============================================================================
 *
 * Ce fichier est un FILET, pas une spécification. Il est écrit AVANT la
 * refactorisation de l'écran et fige ce que le code fait AUJOURD'HUI, pour qu'on
 * puisse le réécrire en sachant à chaque étape si on a changé quelque chose sans
 * le vouloir.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'IL Y A À FIGER : HUIT CHEMINS POUR UNE SEULE QUESTION
 * ----------------------------------------------------------------------------
 *
 * PurchaseTable::query() choisit entre HUIT méthodes selon le profil connecté et
 * le contenu de la session. Ces huit méthodes sont aujourd'hui des copies quasi
 * conformes les unes des autres — même « select » de 18 colonnes, même « with »
 * de 6 relations — et seul le « where » change vraiment.
 *
 * C'est précisément ce qui rend la refactorisation risquée SANS filet : en les
 * fusionnant, la moindre condition oubliée élargit silencieusement ce qu'un
 * profil voit. On fige donc d'abord QUI VOIT QUOI, chemin par chemin.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ L'ORDRE DES BRANCHES FAIT PARTIE DU COMPORTEMENT
 * ----------------------------------------------------------------------------
 *
 * Les branches sont testées dans l'ordre où query() les évalue :
 *
 *      1. type = DELEGATION           -> sa délégation
 *      2. type = CONSEIL              -> tout, ou la coopérative de session
 *      3. rôle ADMIN + campagne fixée -> les achats de la coopérative
 *      4. rôle ADMIN + campagne active-> idem, délégués seulement
 *      5. une coopérative déterminée  -> ses délégués
 *      6. rôle ADMIN / DEV / PANELYS  -> tout
 *      7. autres profils              -> leur propre coopérative
 *
 * Deux profils peuvent satisfaire plusieurs conditions à la fois (un compte
 * CONSEIL porteur du rôle administrateur, par exemple) : c'est la PREMIÈRE
 * branche vraie qui gagne. Déplacer une condition lors de la refactorisation
 * changerait donc le résultat sans qu'aucune règle n'ait été réécrite.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON N'INSTANCIE PAS LE COMPOSANT VIA LIVEWIRE
 * ----------------------------------------------------------------------------
 *
 * On appelle query() sur une instance simple du composant. C'est le VRAI chemin
 * de production : query() ne lit que des propriétés publiques, la session et
 * l'utilisateur connecté. Monter le composant Livewire complet exigerait de
 * rendre la vue — donc Redis, et une dizaine de sous-vues Blade — pour vérifier
 * une règle de cloisonnement qui n'en a aucun besoin.
 */
class PurchaseTableScopeTest extends TestCase
{
    use DatabaseTransactions;

    /** La spéculation de référence. Voir la note sur la session, plus bas. */
    private Speculation $cacao;

    /** La campagne EN COURS du Cacao : celle que query() retient par défaut. */
    private Year $campagne;

    private Delegation $nord;
    private Delegation $sud;

    private Agribusiness $coopNord;
    private Agribusiness $coopSud;

    /** Les délégués qui saisissent les achats — le lien coopérative → achat. */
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

        // ⚠️ « DELEGUE » en MAJUSCULES : c'est la valeur que l'application écrit
        // réellement (Delegue\CreateDelegue). L'ancien code filtrait « delegue »
        // en minuscules et ne fonctionnait que parce que MySQL comme SQL Server
        // comparent sans tenir compte de la casse par défaut — une configuration,
        // pas une garantie.
        $this->delegueNord = $this->delegue($this->coopNord, $this->nord);
        $this->delegueSud = $this->delegue($this->coopSud, $this->sud);

        $this->achat($this->delegueNord, 'ACH-NORD-1');
        $this->achat($this->delegueSud, 'ACH-SUD-1');
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Un délégué de terrain, rattaché à une coopérative. */
    private function delegue(Agribusiness $coop, Delegation $delegation): User
    {
        return User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
            'delegation_id' => $delegation->id,
        ]);
    }

    /** Un achat de la campagne en cours, saisi par un délégué donné. */
    private function achat(User $delegue, string $reference, ?Year $campagne = null): Purchase
    {
        return Purchase::factory()
            ->byUser($delegue)
            ->forYear($campagne ?? $this->campagne)
            ->create(['reference' => $reference]);
    }

    /**
     * Un utilisateur porteur d'un RÔLE.
     *
     * ⚠️ Le rôle passe par le pivot maison « role_user », pas par la colonne
     * « type » de users : isAdmin() interroge hasRole(). Poser « type » ne
     * suffirait pas, et l'utilisateur tomberait dans une autre branche du
     * cloisonnement sans la moindre erreur visible.
     */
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
     * Les références que cet utilisateur voit à l'écran.
     *
     * ⚠️ LA SPÉCULATION EST TOUJOURS POSÉE EN SESSION, ET CE N'EST PAS ANODIN.
     * Sans elle, query() retombe sur « Speculation::first() » — la première ligne
     * venue de la table. Le test dépendrait alors de l'ordre de création des
     * spéculations, donc d'un détail que personne ne contrôle.
     *
     * @param array $session Valeurs de session à poser (agribusiness_id,
     *                       speculation_id, year_purchase_id).
     * @param array $etat    Propriétés publiques du composant (agribusiness_id,
     *                       selectedTypePurchase, advancedFilters, filters).
     */
    private function referencesVues(User $user, array $session = [], array $etat = []): array
    {
        $this->actingAs($user);

        session(array_merge(['speculation_id' => $this->cacao->id], $session));

        $table = new PurchaseTable();

        foreach ($etat as $propriete => $valeur) {
            $table->{$propriete} = $valeur;
        }

        return $table->query()->pluck('reference')->all();
    }

    // ------------------------------------------------------------------------
    // BRANCHE 1 — LE PROFIL RÉGIONAL
    // ------------------------------------------------------------------------

    /**
     * 🔐 Un compte DELEGATION ne voit que les achats des coopératives de SA
     * délégation.
     *
     * Le chemin est indirect et mérite d'être lu : achat → utilisateur qui l'a
     * saisi → sa coopérative → la délégation de cette coopérative. Ce n'est PAS
     * la délégation portée par le délégué lui-même.
     */
    public function test_une_delegation_ne_voit_que_les_achats_de_sa_delegation(): void
    {
        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($agent);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertNotContains('ACH-SUD-1', $vues, "Une délégation ne doit pas voir les achats d'une autre délégation.");
    }

    /**
     * Une coopérative désignée explicitement l'emporte sur la délégation.
     *
     * C'est le parcours « je clique sur une coopérative depuis la liste » : le
     * paramètre d'URL agribusiness_id restreint alors l'historique à cette seule
     * coopérative, à l'intérieur du périmètre déjà autorisé.
     */
    public function test_une_delegation_peut_restreindre_a_une_cooperative(): void
    {
        $autreCoopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->achat($this->delegue($autreCoopNord, $this->nord), 'ACH-NORD-2');

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($agent, [], ['agribusiness_id' => $this->coopNord->id]);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertNotContains('ACH-NORD-2', $vues, "Le paramètre agribusiness_id doit borner à une seule coopérative.");
    }

    // ------------------------------------------------------------------------
    // BRANCHE 2 — LE PROFIL NATIONAL
    // ------------------------------------------------------------------------

    /**
     * ⚠️ CONSEIL EST UN PROFIL NATIONAL : IL VOIT TOUT LE PAYS.
     *
     * C'est le Conseil du Café-Cacao. Le profil borné à une seule délégation,
     * c'est DELEGATION. Les deux se ressemblent dans le code — ils sont même
     * traités ensemble à plusieurs endroits — et la confusion a déjà eu lieu sur
     * l'écran des coopératives, où elle avait réduit l'export du Conseil à
     * presque rien. Ne pas « aligner » ce test sur celui de DELEGATION.
     */
    public function test_un_conseil_voit_les_achats_de_toutes_les_delegations(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL', 'delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($conseil);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertContains('ACH-SUD-1', $vues, 'Un rattachement à une délégation ne borne pas un profil national.');
    }

    /** Le Conseil peut se restreindre à une coopérative via la session. */
    public function test_un_conseil_peut_se_restreindre_a_une_cooperative(): void
    {
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil, ['agribusiness_id' => $this->coopNord->id]);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertNotContains('ACH-SUD-1', $vues);
    }

    // ------------------------------------------------------------------------
    // BRANCHES 3 À 6 — LES PROFILS PORTEURS D'UN RÔLE
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ LES QUATRE PROFILS NATIONAUX VOIENT LA MÊME CHOSE : TOUT.
     * ============================================================================
     *
     * ADMINISTRATEUR, CONSEIL, DEVELOPER et PANELYS ont le PAYS pour périmètre.
     * Le seul profil borné à un territoire, c'est DELEGATION.
     *
     * ----------------------------------------------------------------------------
     *  🐞 CE QUE CE TEST A CORRIGÉ
     * ----------------------------------------------------------------------------
     *
     * ADMINISTRATEUR faisait exception, et personne ne l'avait décidé. Deux
     * branches lui étaient réservées AVANT le test des profils globaux ; la
     * seconde se déclenchait dès qu'une campagne était en cours — presque
     * toujours — et bornait aux délégués de la coopérative consultée. Sans
     * coopérative consultée, elle bornait donc à RIEN :
     *
     *     whereIn('user_id', [])   ->   aucune ligne
     *
     * Un administrateur ouvrant l'historique sans avoir d'abord choisi une
     * coopérative voyait une page VIDE, quand un DEVELOPER voyait tout le pays.
     *
     * ⚠️ Ce test est écrit en boucle sur les quatre profils EXPRÈS. Traiter l'un
     * d'eux à part est exactement l'erreur qui vient d'être corrigée : si une
     * branche particulière réapparaît pour l'un, la boucle le dit tout de suite.
     */
    public function test_les_profils_nationaux_voient_tous_les_achats(): void
    {
        $profils = [
            'ADMINISTRATEUR' => $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']),
            'DEVELOPER' => $this->utilisateurAvecRole('DEVELOPER', ['type' => 'DEVELOPER']),
            'PANELYS' => $this->utilisateurAvecRole('PANELYS', ['type' => 'PANELYS']),
            'CONSEIL' => User::factory()->create(['type' => 'CONSEIL']),
        ];

        foreach ($profils as $nom => $user) {
            $vues = $this->referencesVues($user);

            $this->assertContains('ACH-NORD-1', $vues, "Le profil {$nom} ne voit pas les achats du Nord.");
            $this->assertContains('ACH-SUD-1', $vues, "Le profil {$nom} ne voit pas les achats du Sud.");
        }
    }

    /**
     * ⚠️ UN PROFIL NATIONAL RATTACHÉ À UNE COOPÉRATIVE N'EST PAS BORNÉ À ELLE.
     *
     * Cela existe en base : un compte d'administration porte parfois un
     * « agribusiness_id » hérité d'un ancien usage. Sans garde-fou, son périmètre
     * national se refermerait sur cette coopérative — en silence, et sans que
     * personne ne comprenne pourquoi il ne voit qu'une partie du pays.
     */
    public function test_un_profil_national_rattache_a_une_cooperative_voit_quand_meme_tout(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR', [
            'type' => 'ADMIN',
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $vues = $this->referencesVues($admin);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertContains('ACH-SUD-1', $vues, 'Le rattachement a refermé le périmètre national.');
    }

    /**
     * Un profil national qui consulte une coopérative ne voit qu'elle.
     */
    public function test_un_profil_national_consultant_une_cooperative_ne_voit_qu_elle(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']);
        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        foreach (['ADMINISTRATEUR' => $admin, 'CONSEIL' => $conseil] as $nom => $user) {
            $vues = $this->referencesVues($user, ['agribusiness_id' => $this->coopNord->id]);

            $this->assertContains('ACH-NORD-1', $vues, "{$nom} ne voit pas l'achat du délégué.");
            $this->assertNotContains('ACH-SUD-1', $vues, "{$nom} déborde la coopérative consultée.");
        }
    }

    // ------------------------------------------------------------------------
    // ⚠️ LE TYPE D'AGENT QUI A SAISI L'ACHAT — LA SECONDE MOITIÉ DU PÉRIMÈTRE
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ SEULS LES ACHATS SAISIS PAR UN DÉLÉGUÉ COMPTENT — POUR TOUT LE MONDE.
     * ============================================================================
     *
     * Un achat n'est pas rattaché à une coopérative : il l'est à l'UTILISATEUR qui
     * l'a saisi. Or la table « users » contient aussi bien les agents de terrain
     * que les comptes de gestion, et tous peuvent techniquement enregistrer un
     * achat — c'est constatable en base.
     *
     * La règle métier ne retient que les DÉLÉGUÉS : les autres saisies existent en
     * base, mais ce ne sont pas des ventes bord champ.
     *
     * ⚠️ Ce test boucle sur TOUS les profils exprès. Ce filtre n'est pas une
     * particularité d'un écran ou d'un profil : il s'applique partout, sans
     * exception. Le poser dans une seule branche — ce que faisait l'ancien code —
     * faisait lire deux chiffres différents à deux comptes de supervision
     * regardant la même coopérative.
     */
    public function test_seuls_les_achats_saisis_par_un_delegue_apparaissent(): void
    {
        // Quatre comptes de gestion de la même coopérative, chacun avec un achat.
        foreach (['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'MAGASINIER', 'ADG'] as $profil) {
            $gestionnaire = User::factory()->create([
                'type' => $profil,
                'agribusiness_id' => $this->coopNord->id,
            ]);

            $this->achat($gestionnaire, 'ACH-GESTION-' . $profil);
        }

        $profils = [
            'ADMINISTRATEUR' => $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']),
            'PANELYS' => $this->utilisateurAvecRole('PANELYS', ['type' => 'PANELYS']),
            'CONSEIL' => User::factory()->create(['type' => 'CONSEIL']),
            'DELEGATION' => User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]),
            'COOPERATIVE' => User::factory()->create([
                'type' => 'COOPERATIVE',
                'agribusiness_id' => $this->coopNord->id,
            ]),
        ];

        foreach ($profils as $nom => $user) {
            $vues = $this->referencesVues($user);

            $this->assertContains('ACH-NORD-1', $vues, "{$nom} ne voit pas l'achat du délégué.");

            foreach (['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'MAGASINIER', 'ADG'] as $profil) {
                $this->assertNotContains(
                    'ACH-GESTION-' . $profil,
                    $vues,
                    "{$nom} voit un achat saisi par un compte {$profil}, qui n'est pas un délégué."
                );
            }
        }
    }

    // ------------------------------------------------------------------------
    // LE MONDE ACHETEUR — PISTEURS AU LIEU DE DÉLÉGUÉS
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ CHEZ UN ACHETEUR, CE SONT LES PISTEURS QUI COLLECTENT.
     * ============================================================================
     *
     * Acheteurs et coopératives vivent dans la MÊME table « agribusinesses » et ne
     * se distinguent que par la première lettre de leur référence : « A… » pour un
     * acheteur, « S… » pour une coopérative.
     *
     * Le type d'agent retenu suit donc l'ORGANISATION REGARDÉE, et non le profil de
     * celui qui regarde. Un compte ACHETEUR regarde son propre acheteur, et voit
     * des pisteurs ; un administrateur qui consulte ce même acheteur voit
     * exactement la même chose (test suivant).
     */
    public function test_un_acheteur_voit_les_achats_de_ses_pisteurs(): void
    {
        [$acheteur, $pisteur] = $this->acheteurAvecPisteur('A0001');

        $this->achat($pisteur, 'ACH-PISTEUR-1');

        $gerant = User::factory()->create([
            'type' => 'ACHETEUR',
            'agribusiness_id' => $acheteur->id,
        ]);

        $vues = $this->referencesVues($gerant);

        $this->assertContains('ACH-PISTEUR-1', $vues);
        $this->assertNotContains('ACH-NORD-1', $vues, "Un acheteur ne voit pas les achats d'une coopérative.");
    }

    /**
     * ⚠️ LA POPULATION « PISTEUR » EST HÉTÉROGÈNE : IL FAUT LES DEUX FORMES.
     *
     * Certains comptes portent le type « PISTEUR ». D'autres, plus anciens, ont été
     * enregistrés comme « DELEGUE » tout en étant rattachés à un acheteur. C'est la
     * définition qu'encode déjà Pisteur\PisteurTable, et elle est reprise telle
     * quelle : ne retenir que « PISTEUR » ferait disparaître les transactions des
     * comptes historiques, sans aucun signal.
     */
    public function test_un_ancien_pisteur_enregistre_comme_delegue_compte_aussi(): void
    {
        [$acheteur] = $this->acheteurAvecPisteur('A0002');

        $ancien = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $acheteur->id,
        ]);
        $this->achat($ancien, 'ACH-PISTEUR-HISTORIQUE');

        $gerant = User::factory()->create([
            'type' => 'ACHETEUR',
            'agribusiness_id' => $acheteur->id,
        ]);

        $this->assertContains('ACH-PISTEUR-HISTORIQUE', $this->referencesVues($gerant));
    }

    /** Un acheteur ne voit pas les pisteurs d'un autre acheteur. */
    public function test_un_acheteur_ne_voit_pas_les_pisteurs_d_un_autre_acheteur(): void
    {
        [$acheteurA, $pisteurA] = $this->acheteurAvecPisteur('A0003');
        [$acheteurB, $pisteurB] = $this->acheteurAvecPisteur('A0004');

        $this->achat($pisteurA, 'ACH-PISTEUR-A');
        $this->achat($pisteurB, 'ACH-PISTEUR-B');

        $gerant = User::factory()->create([
            'type' => 'ACHETEUR',
            'agribusiness_id' => $acheteurA->id,
        ]);

        $vues = $this->referencesVues($gerant);

        $this->assertContains('ACH-PISTEUR-A', $vues);
        $this->assertNotContains('ACH-PISTEUR-B', $vues);
    }

    /**
     * ⚠️ UN PROFIL NATIONAL CONSULTANT UN ACHETEUR VOIT SES PISTEURS.
     *
     * C'est la conséquence directe du choix « le type d'agent suit l'organisation
     * regardée ». Si le filtre avait suivi le PROFIL DU VISITEUR — la formulation
     * spontanée de la règle — l'administrateur aurait cherché des délégués chez un
     * acheteur qui n'en a pas, et lu une page vide sans comprendre pourquoi.
     */
    public function test_un_profil_national_consultant_un_acheteur_voit_ses_pisteurs(): void
    {
        [$acheteur, $pisteur] = $this->acheteurAvecPisteur('A0005');

        $this->achat($pisteur, 'ACH-PISTEUR-CONSULTE');

        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']);

        $vues = $this->referencesVues($admin, ['agribusiness_id' => $acheteur->id]);

        $this->assertContains('ACH-PISTEUR-CONSULTE', $vues);
    }

    /**
     * Un acheteur et son pisteur.
     *
     * ⚠️ La référence commence par « A » : c'est elle, et elle seule, qui distingue
     * un acheteur d'une coopérative dans la table « agribusinesses ». Avec la
     * référence « AGB… » de la factory par défaut, le test passerait pour la
     * mauvaise raison — « AGB » commence aussi par A.
     *
     * @return array{0: Agribusiness, 1: User}
     */
    private function acheteurAvecPisteur(string $reference): array
    {
        $acheteur = Agribusiness::factory()->forDelegation($this->nord)->create([
            'reference' => $reference,
        ]);

        $pisteur = User::factory()->create([
            'type' => 'PISTEUR',
            'agribusiness_id' => $acheteur->id,
        ]);

        return [$acheteur, $pisteur];
    }

    /**
     * ⚠️ CHOISIR UNE CAMPAGNE NE CHANGE PLUS LE PÉRIMÈTRE.
     *
     * La session porte une valeur « year_purchase_id ». Elle ne servait qu'à
     * faire basculer l'administrateur d'une branche à une autre — deux branches
     * au périmètre différent, ce qui était incompréhensible pour l'utilisateur :
     * choisir une campagne faisait apparaître ou disparaître les achats des
     * superviseurs, sans rapport avec les campagnes.
     *
     * Ces branches ayant disparu, la valeur n'a plus aucun effet. Ce test le
     * vérifie plutôt que de faire confiance à la lecture du code.
     */
    public function test_choisir_une_campagne_ne_change_pas_le_perimetre(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR', ['type' => 'ADMIN']);

        $sansCampagne = $this->referencesVues($admin, ['agribusiness_id' => $this->coopNord->id]);

        $avecCampagne = $this->referencesVues($admin, [
            'agribusiness_id' => $this->coopNord->id,
            'year_purchase_id' => $this->campagne->id,
        ]);

        $this->assertSame($sansCampagne, $avecCampagne);
    }

    // ------------------------------------------------------------------------
    // BRANCHE 7 — LE PROFIL COOPÉRATIVE
    // ------------------------------------------------------------------------

    /**
     * 🔐 Un profil coopérative ne voit que les achats de SA coopérative.
     *
     * Sa coopérative est lue sur son propre compte, pas dans la session : c'est
     * le seul cloisonnement de cet écran qu'un utilisateur ne peut pas influencer.
     */
    public function test_un_profil_cooperative_ne_voit_que_sa_cooperative(): void
    {
        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $this->coopNord->id,
        ]);

        $vues = $this->referencesVues($gerant);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertNotContains('ACH-SUD-1', $vues);
    }

    // ------------------------------------------------------------------------
    // LA CAMPAGNE — COMMUNE À TOUTES LES BRANCHES
    // ------------------------------------------------------------------------

    /** Les achats d'une campagne passée n'apparaissent pas. */
    public function test_les_achats_d_une_campagne_passee_sont_exclus(): void
    {
        $ancienne = Year::factory()->past()->forSpeculation($this->cacao)->create();
        $this->achat($this->delegueNord, 'ACH-ANCIENNE', $ancienne);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertNotContains('ACH-ANCIENNE', $vues);
    }

    /**
     * ⚠️ UNE SPÉCULATION SANS CAMPAGNE EN COURS NE MONTRE RIEN — ET C'EST VOULU.
     *
     * applyYearScope() pose alors « 1 = 0 ». Un cloisonnement qui ne sait pas
     * répondre doit FERMER : mieux vaut une liste vide, qu'on remarque, qu'une
     * liste complète, qu'on ne remarque pas.
     */
    public function test_une_speculation_sans_campagne_en_cours_ne_montre_aucun_achat(): void
    {
        $cafe = Speculation::factory()->create(['speculation_name' => 'Café']);
        Year::factory()->past()->forSpeculation($cafe)->create();

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame([], $this->referencesVues($conseil, ['speculation_id' => $cafe->id]));
    }

    /** « tout » réunit les campagnes en cours de toutes les spéculations. */
    public function test_la_speculation_tout_reunit_les_campagnes_en_cours(): void
    {
        $cafe = Speculation::factory()->create(['speculation_name' => 'Café']);
        $campagneCafe = Year::factory()->current()->forSpeculation($cafe)->create();
        $this->achat($this->delegueNord, 'ACH-CAFE', $campagneCafe);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil, ['speculation_id' => 'tout']);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertContains('ACH-CAFE', $vues);
    }

    // ------------------------------------------------------------------------
    // LES FILTRES DE L'ÉCRAN
    // ------------------------------------------------------------------------

    /** Le filtre « type d'achat » retient les achats sans dépôt-vente. */
    public function test_le_filtre_vente_directe_exclut_les_depots_vente(): void
    {
        $enDepot = $this->achat($this->delegueNord, 'ACH-DEPOT');
        $this->depotVente($enDepot);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $vues = $this->referencesVues($conseil, [], ['selectedTypePurchase' => 'VENTE DIRECTE']);

        $this->assertContains('ACH-NORD-1', $vues);
        $this->assertNotContains('ACH-DEPOT', $vues);
    }

    /**
     * 🔐 LA RECHERCHE NE DOIT JAMAIS PERCER LE CLOISONNEMENT.
     *
     * Le bloc de recherche empile des « orWhere ». Sorti d'un groupe, le premier
     * d'entre eux annule la restriction posée plus haut — en SQL, AND lie plus
     * fort que OR — et l'écran montre alors les achats des autres délégations
     * sans la moindre erreur visible. Ce test garde cette porte.
     */
    public function test_la_recherche_ne_perce_pas_le_cloisonnement(): void
    {
        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $this->nord->id]);

        // On cherche la référence d'un achat d'une AUTRE délégation.
        $vues = $this->referencesVues($agent, [], ['filters' => ['search' => 'ACH-SUD-1']]);

        $this->assertNotContains(
            'ACH-SUD-1',
            $vues,
            'La recherche a fait sortir un achat hors du périmètre de la délégation.'
        );
    }

    /** Un dépôt-vente rattaché à un achat. */
    private function depotVente(Purchase $purchase): void
    {
        DB::table('depotventes')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'agribusiness_id' => $this->coopNord->id,
            'farmer_id' => $purchase->farmer_id,
            'purchase_id' => $purchase->id,
            'due_date' => now()->addDays(30)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
