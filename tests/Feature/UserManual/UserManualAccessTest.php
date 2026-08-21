<?php

namespace Tests\Feature\UserManual;

use App\Models\User;
use App\Support\UserManualAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ACCÈS AU MODULE « GUIDE UTILISATEUR » (PDF)
 * ============================================================================
 *
 * La porte d'entrée : le lien du menu latéral et la page qu'il ouvre. Ce que
 * l'écran affiche ensuite est couvert par UserManualLibraryTest.
 *
 * Une seule permission, parce qu'il n'y a qu'un seul geste :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> le lien du menu, la liste, « Consulter »
 *
 * Les manuels sont déposés dans un dossier du serveur ; rien ne s'ajoute, ne se
 * modifie ni ne se supprime depuis l'application.
 *
 * ⚠️ CE QUE CETTE PERMISSION GARDE EXACTEMENT. Les PDF vivent dans la racine
 * web : le navigateur y accède par leur URL, sans passer par l'application.
 * Elle masque donc le LIEN, pas le DOCUMENT. Ces tests vérifient le lien — il
 * n'y a rien d'autre à vérifier, et c'est justement ce qu'il faut avoir en tête
 * avant de déposer dans ce dossier un document qui ne devrait pas circuler.
 *
 * ⚠️ CE QU'ILS ATTRAPENT, ET QU'AUCUN AUTRE N'ATTRAPERAIT. Un lien de menu
 * absent et un lien de menu interdit ont exactement le même aspect à l'écran :
 * rien. Pas de message, pas d'erreur. Sans test, une porte grande ouverte et une
 * porte murée par erreur se ressemblent, et le défaut ne se voit qu'en
 * production, signalé par un utilisateur.
 */
class UserManualAccessTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    /**
     * Un utilisateur porteur de la permission du module.
     *
     * ⚠️ UN RÔLE DÉDIÉ, PAS UN RÔLE PARTAGÉ. Une permission s'attache à un RÔLE,
     * pas à un compte (grantPermission -> $permission->roles()). Deux
     * utilisateurs de test qui partagent le même rôle partagent donc leurs
     * permissions, et un test « sans permission » se retrouverait à en avoir
     * une. C'est arrivé.
     */
    private function lecteur(): User
    {
        $user = $this->userWithRole('TEST MANUEL — CONSULTATION');
        $this->grantPermission($user, UserManualAccess::PERMISSION_CONSULT);

        return $user;
    }

    // ------------------------------------------------------------------------
    // LA PAGE
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_sans_la_permission(): void
    {
        $this->actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->get(route('backend.user-manuals.index'))
            ->assertForbidden();
    }

    public function test_la_permission_ouvre_la_page(): void
    {
        $this->actingAs($this->lecteur())
            ->get(route('backend.user-manuals.index'))
            ->assertOk();
    }

    /**
     * Un utilisateur sans permission est refusé, et un visiteur non connecté
     * (null) aussi. Ce dernier cas n'est pas théorique : les vues appellent
     * cette méthode avec auth()->user(), qui vaut null hors session — sans le
     * garde, ce serait une erreur fatale de rendu.
     */
    public function test_un_utilisateur_sans_permission_et_un_visiteur_sont_refuses(): void
    {
        $sansDroit = $this->userWithRole('ADMIN. COOPERATIVE');

        foreach ([$sansDroit, null] as $user) {
            $this->assertFalse(UserManualAccess::canConsult($user));
            $this->assertFalse(UserManualAccess::canView($user));
        }

        $this->assertTrue(UserManualAccess::canConsult($this->lecteur()));
    }

    // ------------------------------------------------------------------------
    // LE LIEN DU MENU LATÉRAL
    // ------------------------------------------------------------------------

    /**
     * On rend le menu latéral tel quel et on regarde si l'entrée y est. C'est
     * précisément ce que l'utilisateur voit ou ne voit pas, et c'est le seul
     * endroit où une faute de frappe dans le nom d'une permission se remarque :
     * @canany avec un nom inconnu ne lève rien, il répond simplement « non ».
     */
    public function test_le_lien_du_menu_apparait_pour_qui_a_le_droit(): void
    {
        $this->actingAs($this->lecteur());

        $this->assertStringContainsString(
            'Guide utilisateur',
            view('backend.partials.sidebar')->render()
        );
    }

    public function test_le_lien_du_menu_est_masque_sans_permission(): void
    {
        $this->actingAs($this->userWithRole('ADMIN. COOPERATIVE'));

        $this->assertStringNotContainsString(
            'Guide utilisateur',
            view('backend.partials.sidebar')->render()
        );
    }

    // ------------------------------------------------------------------------
    // CE QUE L'ÉCRAN NE DOIT PAS AFFICHER
    // ------------------------------------------------------------------------

    /**
     * Le sélecteur « Sélectionner le produit » (la spéculation : cacao, café…)
     * n'a rien à faire ici : un manuel PDF ne concerne pas une spéculation, et
     * rien sur cet écran ne lit ce choix. Affiché, il proposerait un filtre qui
     * ne filtre rien — l'utilisateur change le produit, la liste ne bouge pas,
     * et il en conclut que l'écran est cassé.
     *
     * ⚠️ POURQUOI CE TEST EXISTE. Le sélecteur est posé dans le LAYOUT partagé,
     * et il s'affiche PAR DÉFAUT : c'est une liste d'EXCLUSION (backend/layouts/
     * app.blade.php) qui le retire, page par page. Un écran nouveau en hérite
     * donc sans que personne l'ait demandé. Et la comparaison porte sur le
     * segment d'URL ENTIER : « guide » ne couvre pas « guide-utilisateur ».
     * Deux façons de le voir revenir sans que personne touche à ce module.
     */
    public function test_le_selecteur_de_speculation_ne_s_affiche_pas(): void
    {
        $response = $this->actingAs($this->lecteur())
            ->get(route('backend.user-manuals.index'));

        $response->assertOk();
        $response->assertDontSee('Sélectionner le produit', false);
    }
}
