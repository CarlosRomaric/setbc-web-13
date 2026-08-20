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
 * Cette première tranche ne pose que la porte d'entrée : le lien du menu
 * latéral et la page qu'il ouvre. Le tableau des PDF et le dépôt de fichiers
 * viendront ensuite — mais l'accès, lui, se verrouille MAINTENANT, avant que
 * du contenu ne circule.
 *
 * Deux permissions, deux gestes distincts :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> voir la liste, télécharger un PDF
 *   MANUEL UTILISATEUR GESTION      -> déposer, remplacer, supprimer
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

    /** Un lecteur : il consulte et télécharge, il ne dépose rien. */
    private function reader(): User
    {
        $user = $this->userWithRole('ADMIN. COOPERATIVE');
        $this->grantPermission($user, UserManualAccess::PERMISSION_CONSULT);

        return $user;
    }

    /** Un gestionnaire : il dépose les PDF. */
    private function manager(): User
    {
        $user = $this->userWithRole('DEVELOPER');
        $this->grantPermission($user, UserManualAccess::PERMISSION_MANAGE);

        return $user;
    }

    // ------------------------------------------------------------------------
    // LA PAGE
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_sans_aucune_des_deux_permissions(): void
    {
        $this->actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->get(route('backend.user-manuals.index'))
            ->assertForbidden();
    }

    public function test_la_permission_de_consultation_ouvre_la_page(): void
    {
        $this->actingAs($this->reader())
            ->get(route('backend.user-manuals.index'))
            ->assertOk();
    }

    /**
     * Gérer implique voir. Un gestionnaire qui n'aurait reçu QUE la permission
     * de dépôt doit tout de même entrer — sinon il déposerait à l'aveugle, sans
     * voir ce qui est déjà en ligne. On ne l'oblige donc pas à cumuler les deux.
     */
    public function test_la_permission_de_gestion_seule_ouvre_aussi_la_page(): void
    {
        $this->actingAs($this->manager())
            ->get(route('backend.user-manuals.index'))
            ->assertOk();
    }

    // ------------------------------------------------------------------------
    // LA DÉCISION, POSÉE DIRECTEMENT
    // ------------------------------------------------------------------------

    /**
     * C'est la PERMISSION qui décide, jamais le rôle écrit en dur : un
     * administrateur peut ouvrir la consultation à qui il veut depuis l'écran
     * de gestion des rôles, sans qu'on redéploie quoi que ce soit.
     */
    public function test_les_deux_permissions_restent_independantes(): void
    {
        $reader = $this->reader();
        $manager = $this->manager();

        // Le lecteur voit, mais ne dépose pas.
        $this->assertTrue(UserManualAccess::canConsult($reader));
        $this->assertFalse(UserManualAccess::canManage($reader));

        // Le gestionnaire dépose ; il n'a pas reçu la consultation, et pourtant
        // il entre — c'est canView qui fait ce pont, et lui seul.
        $this->assertTrue(UserManualAccess::canManage($manager));
        $this->assertFalse(UserManualAccess::canConsult($manager));
        $this->assertTrue(UserManualAccess::canView($manager));
    }

    /**
     * Un utilisateur sans permission ne passe aucune des trois questions, et un
     * visiteur non connecté (null) non plus. Ce dernier cas n'est pas
     * théorique : les vues appellent ces méthodes avec auth()->user(), qui vaut
     * null hors session — sans le garde, ce serait une erreur fatale de rendu.
     */
    public function test_un_utilisateur_sans_permission_et_un_visiteur_sont_refuses(): void
    {
        $sansDroit = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->assertFalse(UserManualAccess::canConsult($sansDroit));
        $this->assertFalse(UserManualAccess::canManage($sansDroit));
        $this->assertFalse(UserManualAccess::canView($sansDroit));

        $this->assertFalse(UserManualAccess::canConsult(null));
        $this->assertFalse(UserManualAccess::canManage(null));
        $this->assertFalse(UserManualAccess::canView(null));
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
        $this->actingAs($this->reader());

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
}
