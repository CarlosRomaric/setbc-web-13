<?php

namespace Tests\Feature\Sidebar;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ENTRÉE « DEMANDE DE RECHARGEMENT DÉLÉGUÉ » DU MENU LATÉRAL
 * ============================================================================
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

    public function test_le_profil_cooperative_voit_demande_de_rechargement_delegue(): void
    {
        $menu = $this->sidebarPour('ADMIN. COOPERATIVE');

        /**
         * Le libellé COMPLET, « délégué » compris.
         *
         * ⚠️ Ce mot n'est pas un détail : plus bas dans le menu, le sous-menu
         * « Rechargements » contient un lien (aujourd'hui commenté) intitulé
         * « Demande de rechargement » tout court, qui mène à un AUTRE écran.
         * Chercher la chaîne tronquée ferait passer ce test même si les deux
         * entrées finissaient par porter le même nom — c'est-à-dire au moment
         * précis où il devrait alerter.
         */
        $this->assertStringContainsString('Demande de rechargement délégué', $menu);

        // Et l'ancien libellé a bien disparu pour ce profil.
        $this->assertStringNotContainsString('Notifications', $menu);
    }

    /**
     * ⚠️ LE TEST QUI GARDE L'AUTRE ENTRÉE. « Notification » au singulier mène à
     * l'activation des comptes délégués : elle n'a rien à voir avec les
     * rechargements et ne doit PAS avoir été renommée au passage.
     *
     * Sans cette vérification, un rechercher-remplacer un peu large sur
     * « Notification » emporterait les deux, et le profil administrateur
     * perdrait le chemin vers l'activation des délégués — un écran par lequel
     * passe chaque nouveau compte terrain.
     */
    public function test_l_entree_notification_des_administrateurs_est_intacte(): void
    {
        // NOTIFICATION ADMIN commande cette entrée : sans elle, le menu est vide
        // et le test passerait ou échouerait pour la mauvaise raison.
        $menu = $this->sidebarPour('ADMINISTRATEUR', 'NOTIFICATION ADMIN');

        $this->assertStringContainsString('Notification', $menu);
        $this->assertStringNotContainsString('Demande de rechargement délégué', $menu);
    }
}
