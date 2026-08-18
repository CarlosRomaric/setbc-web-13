<?php

namespace Tests\Feature\Chargement;

use App\Http\Livewire\Chargement\ChargementTable;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA LISTE DES CHARGEMENTS (ChargementTable) — QUI VOIT QUOI
 * ============================================================================
 *
 * Ce fichier a commencé comme un FILET de caractérisation : il figeait ce que
 * l'écran faisait, défauts compris, pour qu'on puisse le réécrire sans rien
 * changer par accident. L'extraction faite, il est devenu ce qu'il est
 * aujourd'hui : la SPÉCIFICATION du cloisonnement de cet écran.
 *
 * Les tests qui figeaient un comportement faux ont été RETOURNÉS, un par un,
 * avec le correctif sous les yeux — c'était le but de l'exercice. On les
 * reconnaît à leur bloc « CE QUI SE PASSAIT AVANT ».
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE, EN UN TABLEAU
 * ----------------------------------------------------------------------------
 *
 *   profil                                        périmètre
 *   -------------------------------------------   -------------------------
 *   type DELEGATION                               sa seule délégation
 *   type CONSEIL, rôle ADMINISTRATEUR,            le pays entier
 *      rôle DEVELOPER, rôle PANELYS
 *   tout autre compte rattaché à une coopérative  sa seule coopérative
 *   tout autre compte SANS coopérative            rien
 *
 * ⚠️ L'ORDRE EST DU COMPORTEMENT. DELEGATION est testé EN PREMIER : un compte
 * régional qui porterait aussi un rôle d'administration reste borné à sa
 * délégation. Le profil le plus restrictif l'emporte. C'est la règle des
 * achats, reprise telle quelle — un test la garde.
 *
 * ⚠️ CE QUI N'A PAS ÉTÉ REPRIS DES ACHATS. Là-bas, le périmètre se calcule en
 * DEUX temps : quelle organisation, puis quels AGENTS de cette organisation —
 * et seuls les achats saisis par un DÉLÉGUÉ comptent. Cette seconde règle ne se
 * transpose PAS ici : un chargement est demandé par un ADG ou un compte
 * coopérative, jamais par un délégué. La recopier aurait vidé tous les écrans.
 * C'est exactement le piège que ce dépôt connaît : ne pas déduire une règle de
 * cloisonnement du comportement d'un autre écran.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE RATTACHEMENT À UNE COOPÉRATIVE EST INDIRECT
 * ----------------------------------------------------------------------------
 *
 * « chargements » ne porte pas de agribusiness_id. Le lien est :
 *
 *      chargement -> user_id -> users.agribusiness_id -> agribusinesses.delegation_id
 *
 * D'où le décor : deux délégations, une coopérative dans chacune, un compte
 * dans chaque coopérative, un chargement demandé par chacun de ces comptes.
 *
 * ⚠️ La délégation se lit sur la COOPÉRATIVE de l'auteur, PAS sur la colonne
 * delegation_id de l'auteur lui-même. Les deux existent et ne disent pas la
 * même chose.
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
    private Delegation $sud;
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
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->coopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->coopSud = Agribusiness::factory()->forDelegation($this->sud)->create();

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
     * Un compte porteur d'un RÔLE.
     *
     * ⚠️ Le rôle passe par le pivot maison « role_user », pas par la colonne
     * « type » : isAdmin(), isDeveloper() et isPanelysAgent() interrogent
     * hasRole(). Poser « type » ne suffirait pas, et le compte tomberait dans
     * une autre branche du cloisonnement sans la moindre erreur visible.
     */
    private function compteAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create(array_merge(['type' => 'AUTRES'], $attributs));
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
     * Les références que ce compte voit à l'écran.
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
    // LES PROFILS COOPÉRATIVE
    // ------------------------------------------------------------------------

    public function test_un_compte_cooperative_ne_voit_que_sa_cooperative(): void
    {
        $vues = $this->referencesVues($this->agentNord);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertNotContains('CHG-SUD-1', $vues, "Une coopérative ne doit pas voir les chargements d'une autre.");
    }

    /**
     * Les trois types coopérative ont le MÊME périmètre.
     *
     * En fusionnant les branches, oublier l'un de ces trois types viderait son
     * écran sans aucune erreur.
     */
    public function test_adg_et_superviseur_ont_le_meme_perimetre_que_la_cooperative(): void
    {
        foreach (['ADG', 'COOPERATIVE-SUPERVISEUR'] as $type) {
            $vues = $this->referencesVues($this->compte($type, $this->coopNord));

            $this->assertContains('CHG-NORD-1', $vues, "Le type {$type} doit voir sa coopérative.");
            $this->assertNotContains('CHG-SUD-1', $vues, "Le type {$type} ne doit pas voir une autre coopérative.");
        }
    }

    /**
     * Tout autre compte rattaché à une coopérative y est borné aussi.
     *
     * MAGASINIER n'est pas un « type coopérative » au sens de la liste, mais il
     * appartient bien à une coopérative : il en voit les chargements, et rien
     * d'autre.
     */
    public function test_un_magasinier_est_borne_a_sa_cooperative(): void
    {
        $vues = $this->referencesVues($this->compte('MAGASINIER', $this->coopNord));

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertNotContains('CHG-SUD-1', $vues);
    }

    /**
     * 🔐 UN COMPTE SANS COOPÉRATIVE ET SANS PROFIL NATIONAL NE VOIT RIEN.
     *
     * C'est le choix de la porte FERMÉE. Un périmètre qu'on ne sait pas calculer
     * ne doit pas se traduire par « alors tout » : c'est exactement ainsi que ce
     * dépôt s'est déjà retrouvé avec des fichiers d'export qui débordaient leur
     * destinataire. Mieux vaut un écran vide, qui se remarque et se signale,
     * qu'un écran trop plein, qui ne se remarque pas.
     */
    public function test_un_compte_sans_cooperative_ni_profil_national_ne_voit_rien(): void
    {
        $vues = $this->referencesVues($this->compte('MAGASINIER', null));

        $this->assertSame([], $vues, 'Un périmètre indéterminé doit fermer la porte, pas l’ouvrir en grand.');
    }

    // ------------------------------------------------------------------------
    // LE PROFIL RÉGIONAL
    // ------------------------------------------------------------------------

    /**
     * Un compte DELEGATION ne voit que les chargements de SA délégation.
     *
     * CE QUI SE PASSAIT AVANT : la branche « autres profils » ne posait AUCUNE
     * restriction. Un compte DELEGATION voyait la totalité des chargements du
     * pays — comme un MAGASINIER, comme un ADMIN. ACHETEUR, sans que personne
     * l'ait décidé.
     *
     * Le chemin est indirect et mérite d'être lu : chargement -> compte qui l'a
     * demandé -> sa coopérative -> la délégation de cette coopérative.
     */
    public function test_une_delegation_ne_voit_que_sa_delegation(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($agent);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertNotContains('CHG-SUD-1', $vues, 'Une délégation ne doit pas voir une autre délégation.');
    }

    /**
     * ⚠️ LE PROFIL LE PLUS RESTRICTIF L'EMPORTE.
     *
     * Un compte DELEGATION qui porte AUSSI le rôle ADMINISTRATEUR reste borné à
     * sa délégation. Autrement dit : l'ordre des branches est du comportement,
     * et déplacer le test de DELEGATION après celui des profils nationaux
     * ouvrirait le pays à ce compte sans qu'aucune règle n'ait été réécrite.
     */
    public function test_une_delegation_reste_bornee_meme_avec_un_role_national(): void
    {
        $agent = $this->compteAvecRole('ADMINISTRATEUR', [
            'type' => 'DELEGATION',
            'delegation_id' => $this->nord->id,
        ]);

        $vues = $this->referencesVues($agent);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertNotContains(
            'CHG-SUD-1',
            $vues,
            'DELEGATION doit être évalué AVANT les profils nationaux : le plus restrictif gagne.'
        );
    }

    /** Une délégation sans délégation renseignée ne voit rien — porte fermée. */
    public function test_une_delegation_sans_delegation_renseignee_ne_voit_rien(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => null]);

        $this->assertSame([], $this->referencesVues($agent));
    }

    // ------------------------------------------------------------------------
    // LES PROFILS NATIONAUX
    // ------------------------------------------------------------------------

    /**
     * ⚠️ CONSEIL EST NATIONAL, ET IL EST IDENTIFIÉ PAR SON « type ».
     *
     * Les trois autres profils nationaux le sont par leur RÔLE. Ce mélange
     * n'est pas élégant, mais c'est ainsi que le reste de l'application procède
     * — et la confusion CONSEIL / DELEGATION a déjà coûté cher ailleurs : elle
     * avait réduit l'export du Conseil à presque rien.
     */
    public function test_les_profils_nationaux_voient_tout_le_pays(): void
    {
        $profils = [
            'CONSEIL (type)' => $this->compte('CONSEIL', null),
            'ADMINISTRATEUR (rôle)' => $this->compteAvecRole('ADMINISTRATEUR'),
            'DEVELOPER (rôle)' => $this->compteAvecRole('DEVELOPER'),
            'PANELYS (rôle)' => $this->compteAvecRole('PANELYS'),
        ];

        foreach ($profils as $libelle => $agent) {
            $vues = $this->referencesVues($agent);

            $this->assertContains('CHG-NORD-1', $vues, "{$libelle} doit voir le Nord.");
            $this->assertContains('CHG-SUD-1', $vues, "{$libelle} doit voir le Sud.");
        }
    }

    // ------------------------------------------------------------------------
    // LA RECHERCHE
    // ------------------------------------------------------------------------

    /**
     * 🔐 LA RECHERCHE NE PERCE PAS LE CLOISONNEMENT.
     *
     * CE QUI SE PASSAIT AVANT : query() enchaînait « ->when(recherche, ...) »
     * puis « ->whereIn('user_id', ...) ». Le « when » de Laravel n'ouvre PAS de
     * parenthèse, et en SQL le AND lie plus fort que le OR. Le périmètre ne
     * portait donc que sur le DERNIER terme :
     *
     *   where reference like ? or quantity like ? or ... and user_id in (...)
     *
     * Un compte de la coopérative Nord qui cherchait la référence d'un
     * chargement du Sud le voyait — et ne voyait QUE lui.
     *
     * Le correctif tient en un groupe : toutes les conditions de recherche sont
     * enfermées dans un « where(function ($sous) { ... }) », posé APRÈS le
     * cloisonnement. Ne jamais sortir un « orWhere » de ce groupe.
     */
    public function test_la_recherche_ne_perce_pas_le_cloisonnement(): void
    {
        $vues = $this->referencesVues($this->agentNord, ['filters' => ['search' => 'CHG-SUD-1']]);

        $this->assertNotContains(
            'CHG-SUD-1',
            $vues,
            "La recherche a fait remonter le chargement d'une AUTRE coopérative : un orWhere est "
            . 'probablement sorti du groupe.'
        );
    }

    /** La recherche trouve bien ce qu'elle doit trouver, à l'intérieur du périmètre. */
    public function test_la_recherche_trouve_dans_le_perimetre(): void
    {
        $vues = $this->referencesVues($this->agentNord, ['filters' => ['search' => 'CHG-NORD-1']]);

        $this->assertSame(['CHG-NORD-1'], $vues);
    }

    /**
     * La recherche fonctionne pour TOUS les profils.
     *
     * CE QUI SE PASSAIT AVANT : la branche « autres profils » cherchait dans une
     * colonne « delegation_name » qui n'existe pas sur « chargements ». Le
     * moteur refusait la requête : erreur 500 dès qu'un administrateur, une
     * délégation ou un magasinier tapait quoi que ce soit dans le champ de
     * recherche. Ce test appelait alors expectException.
     */
    public function test_la_recherche_fonctionne_pour_un_profil_non_cooperative(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $vues = $this->referencesVues($agent, ['filters' => ['search' => 'CHG-NORD-1']]);

        $this->assertSame(['CHG-NORD-1'], $vues);
    }

    // ------------------------------------------------------------------------
    // LE FILTRE DE STATUT
    // ------------------------------------------------------------------------

    /**
     * Chaque valeur du menu déroulant correspond à un statut stocké.
     *
     * ⚠️ La correspondance n'est PAS une simple égalité : le menu envoie
     * « en attente » et « terminé » en minuscules, la base stocke « En attente »
     * et « Terminé ». La traduction est écrite valeur par valeur.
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
            'en pause' => 'CHG-PAUSE',
        ];

        foreach ($attendu as $choixDuMenu => $reference) {
            $vues = $this->referencesVues($this->agentNord, ['selectedStatus' => $choixDuMenu]);

            $this->assertSame([$reference], $vues, "Le choix « {$choixDuMenu} » doit ne ramener que {$reference}.");
        }
    }

    /**
     * ⚠️ UNE VALEUR INCONNUE NE FILTRE PLUS RIEN.
     *
     * CE QUI SE PASSAIT AVANT : le code testait « en attente », « terminé »,
     * « Démarré », et envoyait TOUT LE RESTE sur « En pause » — un « else » sans
     * garde. Le menu n'émettant que « en pause », le résultat était juste par
     * accident. Une valeur inconnue — menu enrichi, paramètre forgé — filtrait
     * silencieusement sur « En pause ».
     *
     * Désormais « en pause » est une entrée du tableau de correspondance comme
     * les autres, et ce qui n'y figure pas ne restreint rien.
     */
    public function test_une_valeur_de_statut_inconnue_ne_restreint_rien(): void
    {
        $this->chargement($this->agentNord, 'CHG-TERMINE', ['status' => 'Terminé']);

        $vues = $this->referencesVues($this->agentNord, ['selectedStatus' => 'valeur-inexistante']);

        $this->assertContains('CHG-NORD-1', $vues);
        $this->assertContains('CHG-TERMINE', $vues);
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
     * Les deux menus filtrent pour TOUS les profils.
     *
     * CE QUI SE PASSAIT AVANT : le filtre de statut et celui de campagne
     * n'étaient appliqués que dans la branche coopérative. Pour un compte
     * DELEGATION, MAGASINIER ou administrateur, les deux menus déroulants
     * étaient DÉCORATIFS : on choisissait, rien ne bougeait, et rien ne le
     * signalait.
     *
     * ⚠️ Ce défaut ne s'attrape pas en testant les filtres sur un seul profil :
     * c'est le croisement « filtre × branche » qui le révèle.
     */
    public function test_les_menus_statut_et_campagne_filtrent_pour_tous_les_profils(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $this->chargement($this->agentNord, 'CHG-TERMINE', ['status' => 'Terminé']);
        $this->chargement($this->agentNord, 'CHG-PASSEE', ['year' => $this->campagnePassee]);

        $vues = $this->referencesVues($agent, ['selectedStatus' => 'terminé']);
        $this->assertSame(['CHG-TERMINE'], $vues, 'Le menu de statut doit filtrer hors branche coopérative.');

        $vues = $this->referencesVues($agent, ['selectedYear' => $this->campagnePassee->id]);
        $this->assertSame(['CHG-PASSEE'], $vues, 'Le menu de campagne doit filtrer hors branche coopérative.');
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
