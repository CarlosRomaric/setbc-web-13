<?php

namespace Tests\Feature\Sidebar;

use App\Models\Agribusiness;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE SOUS-MENU « COMPTES DÉLÉGUÉS » DU MENU LATÉRAL
 * ============================================================================
 *
 * Il regroupe deux écrans qui parlent du même compte : « Notifications » (les
 * demandes de rechargement des délégués) et « Historique débit - crédit ».
 *
 *
 * Ce lien s'appelait « Notifications », alors qu'il mène — et n'a jamais mené
 * qu'à — l'écran des demandes de rechargement (/alerte-recharges). La pastille
 * rouge qu'il porte compte d'ailleurs des demandes de rechargement, rien
 * d'autre.
 *
 * ⚠️ POURQUOI CE RENOMMAGE MÉRITE UN TEST, ALORS QU'UN LIBELLÉ NE CASSE RIEN.
 *
 * Le menu latéral contient DEUX entrées voisines que rien ne distingue au
 * premier regard :
 *
 *   « Notification » (singulier)  -> profils ADMIN / DEVELOPER / PANELYS,
 *                                    mène à l'activation des comptes délégués
 *   « Notifications » (pluriel)   -> profil coopérative, mène aux demandes
 *                                    de rechargement                  ← celui-ci
 *
 * Elles sont dans le MÊME fichier, portent la MÊME icône, et ne s'affichent
 * jamais ensemble (@if / @elseif) — donc personne ne les voit côte à côte pour
 * s'apercevoir de la confusion. Renommer la mauvaise des deux ne se verrait
 * qu'en production, signalé par un utilisateur qui ne trouve plus son écran.
 * Ce test fixe laquelle a été renommée.
 */
class RechargeRequestMenuTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    /**
     * Le menu latéral tel qu'il est rendu pour ce profil.
     *
     * ⚠️ LE RÔLE NE SUFFIT PAS, IL FAUT AUSSI LA PERMISSION. Le menu est
     * intégralement piloté par @canany : un ADMINISTRATEUR sans permission voit
     * un menu VIDE. C'est d'ailleurs le repère qui a servi à trancher un faux
     * bug sur ce projet — si des comptes n'avaient réellement aucun rôle en
     * production, leur menu serait entièrement vide, ce qui se serait vu depuis
     * longtemps.
     */
    private function sidebarPour(string $role, ?string $permission = null): string
    {
        $user = $this->userWithRole($role);

        if ($permission !== null) {
            $this->grantPermission($user, $permission);
        }

        $this->actingAs($user);

        return view('backend.partials.sidebar')->render();
    }

    /**
     * Le menu, avec plusieurs permissions et une structure de rattachement.
     *
     * ⚠️ LA RÉFÉRENCE DE LA STRUCTURE CHANGE LES MOTS À L'ÉCRAN. Un préfixe
     * « SC » désigne une coopérative, dont les agents sont des DÉLÉGUÉS ;
     * partout ailleurs ce sont des PISTEURS. Le titre du sous-menu suit cette
     * règle, comme l'entrée historique qu'il contient.
     */
    private function sidebarPourAvec(string $role, array $permissions, ?string $referenceStructure = null): string
    {
        $user = $this->userWithRole($role);

        foreach ($permissions as $permission) {
            $this->grantPermission($user, $permission);
        }

        if ($referenceStructure !== null) {
            $cooperative = Agribusiness::factory()->create(['reference' => $referenceStructure]);
            $user->agribusiness_id = $cooperative->id;
            $user->save();
            $user->refresh();
        }

        $this->actingAs($user);

        return view('backend.partials.sidebar')->render();
    }

    /**
     * ⚠️ LES DEUX ENTRÉES SONT BIEN DANS LE MÊME SOUS-MENU.
     *
     * Elles vivaient à 160 lignes d'écart dans le fichier, l'une dans une
     * branche @elseif, l'autre dans un @canany indépendant. Les réunir a
     * demandé de déplacer du Blade : ce test vérifie qu'aucune des deux n'a été
     * perdue au passage.
     */
    public function test_le_sous_menu_reunit_les_deux_ecrans(): void
    {
        $menu = $this->sidebarPourAvec(
            'ADMIN. COOPERATIVE',
            ['LISTE DES OPERATIONS DELEGUE'],
            'SC-TEST-001'
        );

        $this->assertStringContainsString('Comptes délégués', $menu);
        $this->assertStringContainsString(route('backend.recharge-requests.index'), $menu);
        $this->assertStringContainsString(route('backend.delegues.operations'), $menu);
    }

    /**
     * Chez un acheteur, les mêmes agents s'appellent des PISTEURS.
     *
     * Sans ce test, le titre pourrait rester figé sur « délégués » et un
     * acheteur lirait « Comptes délégués » au-dessus d'un « Historique …
     * pisteur ». Le mot n'est pas décoratif : il désigne deux métiers.
     */
    public function test_le_titre_suit_le_vocabulaire_de_la_structure(): void
    {
        $menu = $this->sidebarPourAvec(
            'ADMIN. COOPERATIVE',
            ['LISTE DES OPERATIONS DELEGUE'],
            'ACH-TEST-001'
        );

        $this->assertStringContainsString('Comptes pisteurs', $menu);
        $this->assertStringNotContainsString('Comptes délégués', $menu);
    }

    /**
     * ⚠️ UN SEUL DROIT SUFFIT À AFFICHER LE PARENT, MAIS PAS À REMPLIR LE MENU.
     *
     * Si le parent exigeait les DEUX droits, un profil n'en ayant qu'un perdrait
     * l'écran auquel il a droit — silencieusement. S'il n'en filtrait aucun, le
     * menu s'ouvrirait sur du vide. Ce test tient les deux bouts : le parent est
     * là, l'enfant autorisé aussi, et l'autre n'y est pas.
     */
    public function test_un_profil_sans_droit_aux_demandes_garde_l_historique(): void
    {
        $menu = $this->sidebarPourAvec('MAGASINIER', ['LISTE DES OPERATIONS DELEGUE']);

        $this->assertStringContainsString(route('backend.delegues.operations'), $menu);
        $this->assertStringNotContainsString(route('backend.recharge-requests.index'), $menu);
    }

    /**
     * ⚠️ CE TEST S'APPUIE SUR LA ROUTE, PAS SUR LE LIBELLÉ, ET C'EST VOULU.
     *
     * Deux entrées du menu s'appellent désormais presque pareil :
     *
     *   « Notification »  (singulier) : ADMIN / DEVELOPER / PANELYS,
     *                                   activation des comptes délégués
     *   « Notifications » (pluriel)   : profils coopérative,
     *                                   demandes de rechargement des délégués
     *
     * Un seul « s » les sépare. Chercher « Notifications » dans le HTML
     * passerait aussi sur « Notification » suivi de n'importe quoi, et
     * assertStringContainsString('Notification') passe sur les DEUX. Le libellé
     * ne peut donc pas servir de preuve.
     *
     * La destination, elle, est sans ambiguïté : /alerte-recharges n'est servie
     * que par cette entrée-là. C'est ce que l'utilisateur obtient en cliquant,
     * et c'est donc ce qu'il faut garder.
     */
    public function test_le_profil_cooperative_atteint_les_demandes_de_rechargement(): void
    {
        $menu = $this->sidebarPour('ADMIN. COOPERATIVE');

        $this->assertStringContainsString(route('backend.recharge-requests.index'), $menu);
        $this->assertStringContainsString('Notifications', $menu);
    }

    /**
     * ⚠️ LE TEST QUI GARDE L'AUTRE ENTRÉE.
     *
     * « Notification » au singulier mène à l'activation des comptes délégués :
     * elle n'a rien à voir avec les rechargements. Sans cette vérification, un
     * rechercher-remplacer un peu large sur « Notification » emporterait les
     * deux, et le profil administrateur perdrait le chemin vers l'activation
     * des délégués — un écran par lequel passe chaque nouveau compte terrain.
     *
     * Là encore c'est la ROUTE qui tranche : on vérifie que l'administrateur
     * n'atteint PAS /alerte-recharges, ce qu'un simple test de libellé serait
     * incapable de dire maintenant que les deux entrées portent le même mot.
     */
    public function test_l_entree_notification_des_administrateurs_est_intacte(): void
    {
        // NOTIFICATION ADMIN commande cette entrée : sans elle, le menu est vide
        // et le test passerait ou échouerait pour la mauvaise raison.
        $menu = $this->sidebarPour('ADMINISTRATEUR', 'NOTIFICATION ADMIN');

        $this->assertStringContainsString('Notification', $menu);
        $this->assertStringNotContainsString(route('backend.recharge-requests.index'), $menu);
    }
}
