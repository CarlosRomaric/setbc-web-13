<?php

namespace Tests\Feature\Chargement;

use App\Http\Livewire\Chargement\ChargementTable;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\Delegation;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA LISTE DES CHARGEMENTS (ChargementTable) — CARACTÉRISATION
 * ============================================================================
 *
 * Ce fichier est un FILET, pas une spécification. Il est écrit AVANT la
 * refactorisation de l'écran et fige ce que le code fait AUJOURD'HUI — défauts
 * compris — pour qu'on puisse le réécrire en sachant, à chaque étape, si on a
 * changé quelque chose sans le vouloir.
 *
 * ⚠️ PLUSIEURS TESTS D'ICI FIGENT UN COMPORTEMENT FAUX. Ils portent tous la
 * mention « DÉFAUT FIGÉ » et disent en clair ce qui devrait se passer. Quand la
 * correction viendra, c'est le test qu'on retournera — délibérément, avec le
 * correctif sous les yeux. C'est tout l'intérêt : sans ces tests, on corrigerait
 * sans savoir ce qu'on casse, et on « corrigerait » peut-être ce qui marchait.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'IL Y A À FIGER : DEUX BRANCHES POUR UNE SEULE QUESTION
 * ----------------------------------------------------------------------------
 *
 * ChargementTable::query() ne connaît que deux chemins :
 *
 *      1. type = COOPERATIVE / COOPERATIVE-SUPERVISEUR / ADG
 *         -> les chargements demandés par les utilisateurs de SA coopérative ;
 *      2. TOUS LES AUTRES PROFILS
 *         -> aucun filtre : la totalité des chargements du pays.
 *
 * La branche 2 attrape aussi bien un ADMINISTRATEUR (à qui c'est peut-être dû)
 * qu'un compte DELEGATION, MAGASINIER ou ADMIN. ACHETEUR (à qui ça ne l'est
 * pas). Le périmètre cible a été tranché : DELEGATION = sa seule délégation,
 * ADMINISTRATEUR / CONSEIL / DEVELOPER / PANELYS = le pays, les autres = leur
 * coopérative. Cette tranche-ci ne l'applique PAS ; elle installe le filet.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE RATTACHEMENT À UNE COOPÉRATIVE EST INDIRECT
 * ----------------------------------------------------------------------------
 *
 * « chargements » ne porte pas de agribusiness_id. Le lien est :
 *
 *      chargement -> user_id -> users.agribusiness_id
 *
 * D'où le décor : deux coopératives, un utilisateur dans chacune, un chargement
 * demandé par chacun de ces utilisateurs.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON N'INSTANCIE PAS LE COMPOSANT VIA LIVEWIRE
 * ----------------------------------------------------------------------------
 *
 * On appelle query() sur une instance simple du composant. C'est le VRAI chemin
 * de production : query() ne lit que des propriétés publiques et l'utilisateur
 * connecté. Monter le composant complet obligerait à rendre la vue — donc les
 * colonnes, leurs sous-vues Blade et les Gates — pour vérifier une règle de
 * cloisonnement qui n'en a aucun besoin.
 */
class ChargementTableScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagneEnCours;
    private Year $campagnePassee;

    private Delegation $nord;
    private Agribusiness $coopNord;
    private Agribusiness $coopSud;

    /** Les demandeurs : c'est par eux que le chargement rejoint une coopérative. */
    private User $agentNord;
    private User $agentSud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagneEnCours = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->campagnePassee = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->coopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->coopSud = Agribusiness::factory()->forDelegation($sud)->create();

        $this->agentNord = $this->compte('COOPERATIVE', $this->coopNord);
        $this->agentSud = $this->compte('COOPERATIVE', $this->coopSud);

        $this->chargement($this->agentNord, 'CHG-NORD-1');
        $this->chargement($this->agentSud, 'CHG-SUD-1');
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Un compte d'un type donné, rattaché ou non à une coopérative. */
    private function compte(string $type, ?Agribusiness $coop = null, array $attributs = []): User
    {
        return User::factory()->create(array_merge([
            'type' => $type,
            'agribusiness_id' => $coop ? $coop->id : null,
        ], $attributs));
    }

    /**
     * Un chargement de la campagne en cours, demandé par un compte donné.
     *
     * La clé « year » du tableau d'attributs n'est pas une colonne : c'est un
     * raccourci pour choisir la campagne. On la retire avant de créer.
     */
    private function chargement(User $demandeur, string $reference, array $attributs = []): Chargement
    {
        $campagne = $attributs['year'] ?? $this->campagneEnCours;
        unset($attributs['year']);

        return Chargement::factory()
            ->byUser($demandeur)
            ->forYear($campagne)
            ->create(array_merge(['reference' => $reference], $attributs));
    }

    /**
     * Les références que cet utilisateur voit à l'écran.
     *
     * @param array $etat Propriétés publiques du composant : « filters »
     *                    (search, start_date, end_date), « selectedStatus »,
     *                    « selectedYear ».
     */
    private function referencesVues(User $user, array $etat = []): array
    {
        $this->actingAs($user);

        $table = new ChargementTable();

        foreach ($etat as $propriete => $valeur) {
            $table->{$propriete} = $valeur;
        }

        return $table->query()->pluck('reference')->all();
    }

    // ------------------------------------------------------------------------
    // BRANCHE 1 — LES PROFILS COOPÉRATIVE
    // ------------------------------------------------------------------------

    /**
     * Un compte coopérative ne voit que les chargements demandés depuis SA
     * coopérative.
     */
    public function test_un_compte_cooperative_ne_voit_que_sa_cooperative(): void
    {
        $vues = $this->referencesVues($this->agentNord);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertNotContains('CHG-SUD-1', $vues, "Une coopérative ne doit pas voir les chargements d'une autre.");
    }

    /**
     * Les trois types coopérative empruntent la MÊME branche.
     *
     * Le test vaut surtout pour la refactorisation : en fusionnant les branches,
     * oublier l'un de ces trois types viderait son écran sans aucune erreur.
     */
    public function test_adg_et_superviseur_ont_le_meme_perimetre_que_la_cooperative(): void
    {
        foreach (['ADG', 'COOPERATIVE-SUPERVISEUR'] as $type) {
            $vues = $this->referencesVues($this->compte($type, $this->coopNord));

            $this->assertContains('CHG-NORD-1', $vues, "Le type {$type} doit voir sa coopérative.");
            $this->assertNotContains('CHG-SUD-1', $vues, "Le type {$type} ne doit pas voir une autre coopérative.");
        }
    }

    // ------------------------------------------------------------------------
    // LA RECHERCHE FAIT TOMBER LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /**
     * DÉFAUT FIGÉ — dès qu'on tape dans la recherche, le périmètre saute.
     *
     * CE QUI DEVRAIT SE PASSER : la recherche restreint le résultat À
     * L'INTÉRIEUR du périmètre. Un compte de la coopérative Nord ne devrait
     * JAMAIS voir un chargement de la coopérative Sud, quoi qu'il tape.
     *
     * CE QUI SE PASSE : il voit exactement — et uniquement — celui de l'autre
     * coopérative.
     *
     * POURQUOI. query() enchaîne « ->when(search, ...) » puis
     * « ->whereIn('user_id', ...) ». Le « when » de Laravel N'OUVRE PAS de
     * parenthèse : il exécute simplement la fonction sur le même constructeur.
     * Le SQL produit est donc plat :
     *
     *   where reference like ? or quantity like ? or load_quantity like ?
     *      or exists(spéculation...) or exists(magasin...) and user_id in (?, ?)
     *
     * Or en SQL, AND est prioritaire sur OR. Le « user_id in (...) » ne
     * s'applique qu'au DERNIER terme, et les quatre premiers ratissent toute la
     * table.
     *
     * ⚠️ Le même enchaînement est recopié dans ExportChargementDataJob : le
     * fichier envoyé par mail déborde du périmètre de la même façon.
     */
    public function test_la_recherche_fait_tomber_le_cloisonnement(): void
    {
        $vues = $this->referencesVues($this->agentNord, ['filters' => ['search' => 'CHG-SUD-1']]);

        $this->assertContains(
            'CHG-SUD-1',
            $vues,
            "DÉFAUT FIGÉ : la recherche laisse aujourd'hui remonter le chargement d'une AUTRE coopérative. "
            . 'Si ce test échoue, la fuite a été corrigée — retourner alors en assertNotContains.'
        );
    }

    // ------------------------------------------------------------------------
    // BRANCHE 2 — TOUS LES AUTRES PROFILS
    // ------------------------------------------------------------------------

    /**
     * DÉFAUT FIGÉ — un compte DELEGATION voit la totalité du pays.
     *
     * CE QUI DEVRAIT SE PASSER : DELEGATION est un profil RÉGIONAL (règle
     * tranchée pour les achats) ; il ne devrait voir que les coopératives de sa
     * délégation. Ici il n'y a aucun filtre du tout.
     */
    public function test_un_profil_non_cooperative_voit_tous_les_chargements(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($agent);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertContains(
            'CHG-SUD-1',
            $vues,
            'DÉFAUT FIGÉ : la branche « autres profils » ne pose aucune restriction de périmètre.'
        );
    }

    /**
     * DÉFAUT FIGÉ — la recherche PLANTE pour tout profil non-coopérative.
     *
     * La branche « autres profils » cherche dans une colonne « delegation_name »
     * qui n'existe pas sur « chargements » (la table porte : id, reference,
     * user_id, speculation_id, year_id, quantity, load_quantity, date, status,
     * type_produit, certification_id, end_chargement). Le moteur refuse la
     * requête : l'écran renvoie une erreur 500 dès qu'un administrateur, un
     * magasinier ou une délégation tape quoi que ce soit dans le champ de
     * recherche.
     *
     * ⚠️ Ce test attend donc une EXCEPTION. C'est volontairement inconfortable à
     * lire : c'est ce que vit l'utilisateur.
     */
    public function test_la_recherche_plante_pour_un_profil_non_cooperative(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $this->expectException(QueryException::class);

        $this->referencesVues($agent, ['filters' => ['search' => 'CHG']]);
    }

    // ------------------------------------------------------------------------
    // LE FILTRE DE STATUT
    // ------------------------------------------------------------------------

    /**
     * Chaque valeur du menu déroulant correspond à un statut stocké.
     *
     * ⚠️ La correspondance n'est PAS une simple égalité : le menu envoie
     * « en attente » et « terminé » en minuscules, la base stocke « En attente »
     * et « Terminé ». La traduction est écrite en dur dans query(), valeur par
     * valeur — c'est exactement le genre de détail qu'une refactorisation perd.
     */
    public function test_le_filtre_de_statut_traduit_chaque_valeur_du_menu(): void
    {
        $this->chargement($this->agentNord, 'CHG-TERMINE', ['status' => 'Terminé']);
        $this->chargement($this->agentNord, 'CHG-DEMARRE', ['status' => 'Démarré']);
        $this->chargement($this->agentNord, 'CHG-PAUSE', ['status' => 'En pause']);

        // CHG-NORD-1 est « En attente » (valeur par défaut de la factory).
        $attendu = [
            'en attente' => 'CHG-NORD-1',
            'terminé' => 'CHG-TERMINE',
            'Démarré' => 'CHG-DEMARRE',
        ];

        foreach ($attendu as $choixDuMenu => $reference) {
            $vues = $this->referencesVues($this->agentNord, ['selectedStatus' => $choixDuMenu]);

            $this->assertSame([$reference], $vues, "Le choix « {$choixDuMenu} » doit ne ramener que {$reference}.");
        }
    }

    /**
     * ⚠️ LE PIÈGE DU « SINON ». query() teste « en attente », « terminé »,
     * « Démarré »... et TOUT LE RESTE tombe sur « En pause ».
     *
     * Ce n'est pas un choix : c'est un « else » sans garde. Le menu n'envoie
     * aujourd'hui que « en pause », donc le résultat est juste par accident.
     * Une valeur inconnue — un menu enrichi, un paramètre forgé — filtrerait
     * silencieusement sur « En pause » au lieu de ne rien filtrer.
     */
    public function test_toute_valeur_inconnue_de_statut_retombe_sur_en_pause(): void
    {
        $this->chargement($this->agentNord, 'CHG-PAUSE', ['status' => 'En pause']);

        foreach (['en pause', 'valeur-inexistante'] as $choix) {
            $vues = $this->referencesVues($this->agentNord, ['selectedStatus' => $choix]);

            $this->assertSame(['CHG-PAUSE'], $vues, "Le choix « {$choix} » retombe aujourd'hui sur « En pause ».");
        }
    }

    /** La valeur « tout » n'applique aucun filtre de statut. */
    public function test_le_statut_tout_n_applique_aucun_filtre(): void
    {
        $this->chargement($this->agentNord, 'CHG-TERMINE', ['status' => 'Terminé']);

        $vues = $this->referencesVues($this->agentNord, ['selectedStatus' => 'tout']);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertContains('CHG-TERMINE', $vues);
    }

    /**
     * DÉFAUT FIGÉ — les DEUX menus déroulants sont décoratifs hors coopérative.
     *
     * Le filtre de statut et celui de campagne ne sont appliqués que dans la
     * branche coopérative. Pour un compte DELEGATION, MAGASINIER ou
     * administrateur, choisir « Terminé » ou une campagne ne change RIEN à
     * l'écran — et rien ne le signale.
     *
     * ⚠️ Ce défaut ne s'attrape pas en testant les filtres sur un seul profil :
     * c'est le croisement « filtre × branche » qui le révèle. Il a d'ailleurs
     * failli m'échapper, et c'est en réécrivant la requête que je l'ai vu.
     */
    public function test_les_menus_statut_et_campagne_sont_sans_effet_hors_cooperative(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $this->chargement($this->agentNord, 'CHG-TERMINE', ['status' => 'Terminé']);

        $vues = $this->referencesVues($agent, ['selectedStatus' => 'terminé']);

        $this->assertContains(
            'CHG-NORD-1',
            $vues,
            'DÉFAUT FIGÉ : le menu de statut ne filtre rien hors branche coopérative — '
            . "CHG-NORD-1 est « En attente » et remonte quand même."
        );

        $vues = $this->referencesVues($agent, ['selectedYear' => $this->campagnePassee->id]);

        $this->assertContains(
            'CHG-NORD-1',
            $vues,
            'DÉFAUT FIGÉ : le menu de campagne ne filtre rien hors branche coopérative — '
            . 'CHG-NORD-1 est sur la campagne EN COURS et remonte quand même.'
        );
    }

    // ------------------------------------------------------------------------
    // LE FILTRE DE CAMPAGNE ET LES BORNES DE DATE
    // ------------------------------------------------------------------------

    public function test_le_filtre_de_campagne_restreint_a_la_campagne_choisie(): void
    {
        $this->chargement($this->agentNord, 'CHG-PASSEE', ['year' => $this->campagnePassee]);

        $vues = $this->referencesVues($this->agentNord, ['selectedYear' => $this->campagnePassee->id]);

        $this->assertSame(['CHG-PASSEE'], $vues);
    }

    /**
     * Les bornes de date portent sur « created_at », PAS sur la colonne « date »
     * du chargement — deux dates différentes qui portent presque le même nom.
     */
    public function test_les_bornes_de_date_portent_sur_created_at(): void
    {
        $ancien = $this->chargement($this->agentNord, 'CHG-ANCIEN');
        $ancien->forceFill(['created_at' => now()->subMonths(2)])->save();

        $vues = $this->referencesVues($this->agentNord, [
            'filters' => ['start_date' => now()->subDay()->toDateString()],
        ]);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertNotContains('CHG-ANCIEN', $vues, 'La borne de début doit écarter le chargement le plus ancien.');

        $vues = $this->referencesVues($this->agentNord, [
            'filters' => ['end_date' => now()->subMonth()->toDateString()],
        ]);

        $this->assertContains('CHG-ANCIEN', $vues);
        $this->assertNotContains('CHG-NORD-1', $vues, 'La borne de fin doit écarter le chargement le plus récent.');
    }
}
