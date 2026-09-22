<?php

namespace Tests\Feature\Deployment;

use App\Http\Livewire\Deployment\GitLogTable;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE BOUTON QUI REDEMARRE LES QUEUES NE S'OUVRE QU'A LA PERMISSION
 * ============================================================================
 *
 * Sur /deployment-logs, un bouton demande « horizon:terminate » : les workers
 * finissent leur job en cours, puis repartent avec le code deploye.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE BOUTON EXISTE
 * ----------------------------------------------------------------------------
 *
 * 🐞 Un worker charge le code PHP au demarrage et ne le relit plus. Apres un
 * deploiement, l'ecran sert donc le code neuf pendant que les jobs tournent sur
 * l'ancien. C'est ce qui s'est passe sur l'export des cooperatives : l'ecran
 * filtrait par campagne, et le fichier recu par mail listait encore tout le
 * monde. Aucune erreur, aucun signal — deux versions du meme code en parallele.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUI EST REELLEMENT GARDE ICI
 * ----------------------------------------------------------------------------
 *
 * Un composant Livewire est une ROUTE A PART ENTIERE. Masquer le bouton dans le
 * gabarit n'empeche personne d'appeler l'action depuis le navigateur : c'est la
 * methode qui doit refuser. Ce test appelle donc l'action DIRECTEMENT, sans
 * passer par le bouton, exactement comme le ferait quelqu'un qui l'a compris.
 *
 * ⚠️ LA PERMISSION EST DISTINCTE DE « DEPLOYMENT LOGS ». Lire un historique de
 * commits et couper tous les traitements de fond ne sont pas le meme pouvoir.
 * C'est aussi ce qui permet d'accorder l'un en QA sans jamais semer l'autre en
 * production — les permissions vivent EN BASE, donc par environnement.
 *
 * ⚠️ LES GATES SONT DEFINIES AU BOOT, a partir de la table des permissions
 * (AuthServiceProvider). Une permission creee PENDANT un test arrive donc trop
 * tard pour que sa gate existe : on la redeclare ici a l'identique. Ce test
 * porte sur la decision du composant, pas sur la boucle du provider.
 */
class RedemarrageQueuesTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Declare la gate exactement comme le fait AuthServiceProvider::boot(),
     * et rend la permission pour que l'appelant puisse l'attacher a un role.
     */
    private function permissionDeclaree(string $nom): Permission
    {
        $permission = Permission::firstOrCreate(['name' => $nom], ['name' => $nom]);

        Gate::define($nom, fn ($user) => $user->hasPermissionTo($permission));

        return $permission;
    }

    private function utilisateurAvec(Permission $permission): User
    {
        $role = Role::create(['name' => 'ROLE-' . uniqid()]);

        /**
         * ⚠️ LE CAST EN CHAINE N'EST PAS COSMETIQUE. Sur un modele fraichement
         * cree, « id » est encore un OBJET Ramsey\Uuid, pas une chaine. attach()
         * le prend pour un ensemble d'identifiants et le decompose en ses deux
         * proprietes privees : la requete part avec un permission_id null et
         * echoue sur la contrainte. Le modele relu de la base rendrait bien une
         * chaine — ici on force, c'est plus court et ca ne depend de rien.
         */
        $role->permissions()->attach((string) $permission->id);

        $utilisateur = User::factory()->create();
        $utilisateur->roles()->attach((string) $role->id);

        return $utilisateur->fresh();
    }

    // ------------------------------------------------------------------------
    // LE REFUS
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE CAS QUI COMPTE : l'action est appelee SANS passer par le bouton,
     * comme le ferait quelqu'un qui a compris qu'un composant Livewire est une
     * route. Si la garde n'etait que dans le gabarit, la commande partirait.
     *
     * @test
     */
    public function sans_la_permission_la_commande_ne_part_pas(): void
    {
        $this->permissionDeclaree(GitLogTable::PERMISSION_REDEMARRAGE);

        // Aucun role, donc aucune permission.
        $quidam = User::factory()->create();

        Artisan::shouldReceive('call')->never();

        $composant = Livewire::actingAs($quidam)
            ->test(GitLogTable::class)
            ->call('redemarrerQueues');

        $this->assertSame(
            '',
            $composant->get('queueMessage'),
            "Un refus ne doit jamais afficher le message de succes."
        );
        $this->assertNotSame(
            '',
            $composant->get('queueError'),
            "Le refus doit etre DIT : un bouton muet passe pour un bouton casse."
        );
    }

    // ------------------------------------------------------------------------
    // L'AUTORISATION
    // ------------------------------------------------------------------------

    /** @test */
    public function avec_la_permission_la_commande_horizon_est_demandee(): void
    {
        $permission = $this->permissionDeclaree(GitLogTable::PERMISSION_REDEMARRAGE);
        $developpeur = $this->utilisateurAvec($permission);

        /**
         * ⚠️ « horizon:terminate » ET PAS « queue:restart ». Les workers du
         * projet sont pilotes par Horizon : le drapeau en cache que pose
         * queue:restart ne les concerne pas. Se tromper de commande donnerait un
         * bouton qui repond « c'est fait » sans que rien ne redemarre — le pire
         * resultat possible pour un outil dont on se sert apres un deploiement.
         */
        Artisan::shouldReceive('call')->once()->with('horizon:terminate');

        $composant = Livewire::actingAs($developpeur)
            ->test(GitLogTable::class)
            ->call('redemarrerQueues');

        $this->assertSame('', $composant->get('queueError'));
        $this->assertNotSame('', $composant->get('queueMessage'));
    }

    /**
     * ⚠️ UN BOUTON QUI MENT EST PIRE QUE PAS DE BOUTON. Horizon absent, Redis
     * injoignable : l'utilisateur doit le savoir, pas lire « c'est fait » et
     * repartir en croyant ses queues reparties.
     *
     * @test
     */
    public function un_echec_de_la_commande_est_dit_et_non_masque(): void
    {
        $permission = $this->permissionDeclaree(GitLogTable::PERMISSION_REDEMARRAGE);
        $developpeur = $this->utilisateurAvec($permission);

        Artisan::shouldReceive('call')
            ->once()
            ->with('horizon:terminate')
            ->andThrow(new \RuntimeException('Connection refused'));

        $composant = Livewire::actingAs($developpeur)
            ->test(GitLogTable::class)
            ->call('redemarrerQueues');

        $this->assertSame('', $composant->get('queueMessage'));
        $this->assertStringContainsString('Connection refused', $composant->get('queueError'));
    }

    // ------------------------------------------------------------------------
    // LA PAGE ELLE-MEME
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LA ROUTE N'ETAIT GARDEE QUE PAR « auth ». Le lien du menu est bien
     * entoure d'un canany, mais un canany cache un LIEN — il ne ferme pas une
     * URL. Tant que la page ne montrait qu'un historique de commits, c'etait
     * benin ; elle porte desormais un bouton qui arrete les workers.
     *
     * @test
     */
    public function la_page_est_fermee_a_qui_n_a_pas_la_permission_de_lecture(): void
    {
        $this->permissionDeclaree('DEPLOYMENT LOGS');

        $quidam = User::factory()->create();

        $this->actingAs($quidam)
            ->get(route('backend.deployment.logs'))
            ->assertForbidden();
    }
}
