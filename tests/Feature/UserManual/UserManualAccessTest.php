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
 * La porte d'entrée : le lien du menu latéral et la page qu'il ouvre. Les
 * gestes qui se font DANS la page (déposer, éditer, supprimer, télécharger)
 * sont couverts par ManageUserManualsTest.
 *
 * Quatre permissions, quatre gestes distincts :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> voir la liste, télécharger
 *   MANUEL UTILISATEUR AJOUT        -> déposer un nouveau guide
 *   MANUEL UTILISATEUR EDITION      -> corriger une fiche, remplacer le fichier
 *   MANUEL UTILISATEUR SUPPRESSION  -> retirer un guide
 *
 * ⚠️ CE QUE CES TESTS ATTRAPENT, ET QU'AUCUN AUTRE N'ATTRAPERAIT. Un lien de
 * menu absent et un lien de menu interdit ont exactement le même aspect à
 * l'écran : rien. Pas de message, pas d'erreur. Sans test, une porte grande
 * ouverte et une porte murée par erreur se ressemblent, et le défaut ne se voit
 * qu'en production, signalé par un utilisateur.
 */
class UserManualAccessTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    /**
     * Un utilisateur porteur de CETTE SEULE permission du module.
     *
     * ⚠️ UN RÔLE DIFFÉRENT PAR PERMISSION, ET C'EST INDISPENSABLE. Une permission
     * s'attache à un RÔLE, pas à un compte (grantPermission -> $permission->roles()).
     * Deux utilisateurs de test qui partagent le même rôle partagent donc leurs
     * permissions : le lecteur héritait du droit de dépôt accordé au déposant, et
     * les tests d'indépendance ci-dessous passaient pour de mauvaises raisons —
     * ou échouaient sans qu'on comprenne pourquoi. C'est ce qui s'est produit.
     */
    private function userWith(string $permission): User
    {
        $user = $this->userWithRole('TEST MANUEL — ' . $permission);
        $this->grantPermission($user, $permission);

        return $user;
    }

    // ------------------------------------------------------------------------
    // LA PAGE
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_sans_aucune_des_quatre_permissions(): void
    {
        $this->actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->get(route('backend.user-manuals.index'))
            ->assertForbidden();
    }

    /**
     * N'IMPORTE LAQUELLE des quatre ouvre la page, et c'est délibéré. Quelqu'un
     * qui n'a reçu que le droit de dépôt doit tout de même entrer — sinon il
     * déposerait à l'aveugle, sans voir ce qui est déjà en ligne. On ne l'oblige
     * donc pas à cumuler la consultation par-dessus.
     *
     * On les essaie toutes plutôt qu'une : c'est exactement le genre de liste
     * qu'un ajout ultérieur laisse incomplète, et l'oubli ne se verrait nulle
     * part ailleurs.
     */
    public function test_chacune_des_quatre_permissions_ouvre_la_page(): void
    {
        foreach (UserManualAccess::ALL as $permission) {
            $this->actingAs($this->userWith($permission))
                ->get(route('backend.user-manuals.index'))
                ->assertOk("La permission « {$permission} » devrait ouvrir la page.");
        }
    }

    // ------------------------------------------------------------------------
    // LA DÉCISION, POSÉE DIRECTEMENT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI TIENT TOUT LE DÉCOUPAGE. Les quatre permissions sont
     * INDÉPENDANTES : recevoir l'une n'en donne aucune autre. C'est tout
     * l'intérêt de les avoir séparées — pouvoir confier le dépôt sans confier la
     * suppression, qui efface le fichier du serveur sans retour possible.
     *
     * Si un jour quelqu'un « simplifiait » UserManualAccess en faisant répondre
     * ces méthodes à un droit commun, c'est ici et nulle part ailleurs que ça se
     * verrait : à l'écran, un bouton de trop ressemble à un bouton normal.
     */
    public function test_les_quatre_permissions_restent_independantes(): void
    {
        $lecteur = $this->userWith(UserManualAccess::PERMISSION_CONSULT);
        $deposant = $this->userWith(UserManualAccess::PERMISSION_CREATE);
        $editeur = $this->userWith(UserManualAccess::PERMISSION_EDIT);
        $suppresseur = $this->userWith(UserManualAccess::PERMISSION_DELETE);

        // Le lecteur lit, et rien d'autre.
        $this->assertTrue(UserManualAccess::canConsult($lecteur));
        $this->assertFalse(UserManualAccess::canCreate($lecteur));
        $this->assertFalse(UserManualAccess::canEdit($lecteur));
        $this->assertFalse(UserManualAccess::canDelete($lecteur));

        // Le déposant dépose, mais ne corrige ni ne supprime.
        $this->assertTrue(UserManualAccess::canCreate($deposant));
        $this->assertFalse(UserManualAccess::canEdit($deposant));
        $this->assertFalse(UserManualAccess::canDelete($deposant));

        // L'éditeur corrige, mais ne dépose ni ne supprime.
        $this->assertTrue(UserManualAccess::canEdit($editeur));
        $this->assertFalse(UserManualAccess::canCreate($editeur));
        $this->assertFalse(UserManualAccess::canDelete($editeur));

        // Le suppresseur supprime, et ne dépose pas.
        $this->assertTrue(UserManualAccess::canDelete($suppresseur));
        $this->assertFalse(UserManualAccess::canCreate($suppresseur));

        // Mais tous les quatre entrent dans l'écran.
        foreach ([$lecteur, $deposant, $editeur, $suppresseur] as $user) {
            $this->assertTrue(UserManualAccess::canView($user));
        }
    }

    /**
     * Un utilisateur sans permission ne passe aucune des questions, et un
     * visiteur non connecté (null) non plus. Ce dernier cas n'est pas
     * théorique : les vues appellent ces méthodes avec auth()->user(), qui vaut
     * null hors session — sans le garde, ce serait une erreur fatale de rendu.
     */
    public function test_un_utilisateur_sans_permission_et_un_visiteur_sont_refuses(): void
    {
        $sansDroit = $this->userWithRole('ADMIN. COOPERATIVE');

        foreach ([$sansDroit, null] as $user) {
            $this->assertFalse(UserManualAccess::canConsult($user));
            $this->assertFalse(UserManualAccess::canCreate($user));
            $this->assertFalse(UserManualAccess::canEdit($user));
            $this->assertFalse(UserManualAccess::canDelete($user));
            $this->assertFalse(UserManualAccess::canView($user));
        }
    }

    // ------------------------------------------------------------------------
    // LE LIEN DU MENU LATÉRAL
    // ------------------------------------------------------------------------

    /**
     * On rend le menu latéral tel quel et on regarde si l'entrée y est. C'est
     * précisément ce que l'utilisateur voit ou ne voit pas, et c'est le seul
     * endroit où une faute de frappe dans le nom d'une permission se remarque :
     * @canany avec un nom inconnu ne lève rien, il répond simplement « non ».
     *
     * Les quatre sont essayées, parce que le @canany de la sidebar est une liste
     * écrite à la main : y oublier un nom masquerait le lien à tout un groupe
     * d'utilisateurs, sans la moindre erreur nulle part.
     */
    public function test_le_lien_du_menu_apparait_pour_chacune_des_quatre_permissions(): void
    {
        foreach (UserManualAccess::ALL as $permission) {
            $this->actingAs($this->userWith($permission));

            $this->assertStringContainsString(
                'Guide utilisateur',
                view('backend.partials.sidebar')->render(),
                "Le lien devrait apparaître avec la permission « {$permission} »."
            );
        }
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
        $response = $this->actingAs($this->userWith(UserManualAccess::PERMISSION_CONSULT))
            ->get(route('backend.user-manuals.index'));

        $response->assertOk();
        $response->assertDontSee('Sélectionner le produit', false);
    }
}
