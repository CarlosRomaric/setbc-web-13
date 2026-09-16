<?php

namespace Tests\Feature\Permissions;

use App\Models\Delegation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\BoCccPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES DROITS DU BACK-OFFICE DU CONSEIL
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE TESTE PAS DES BOUTONS, IL TESTE DES PORTES.** Un bouton
 * masqué n'est pas un contrôle d'accès : l'adresse se lit dans le HTML, et un
 * composant Livewire est joignable par sa route interne avec son seul nom. Les
 * deux gestes visés — désactiver un gestionnaire de chargements, consulter les
 * informations Simbox — n'avaient AUCUN contrôle côté serveur.
 *
 * ----------------------------------------------------------------------------
 *  LES DEUX SENS DE L'ÉCHEC
 * ----------------------------------------------------------------------------
 *
 * Chaque règle est vérifiée DEUX FOIS : que le profil visé est refusé, et que le
 * profil autorisé passe toujours. La seconde moitié n'est pas de la politesse :
 * un durcissement qui coupe l'accès à ceux qui en ont besoin est une panne, et
 * la demande est explicite — « ne pas supprimer ces fonctionnalités pour les
 * profils actuellement autorisés ».
 */
class BoCccPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Les Gates sont construits depuis la table `permissions` au démarrage
        // (AuthServiceProvider) : les permissions doivent exister AVANT que la
        // requête de test ne parte.
        foreach (['ADG EDITION', 'USER EDITION', 'DELEGUE EDITION', BoCccPermissionSeeder::SIMBOX_LISTE] as $nom) {
            Permission::firstOrCreate(['name' => $nom], ['name' => $nom]);
        }

        $this->redefinirLesGates();
    }

    /**
     * ============================================================================
     *  ⚠️ POURQUOI LES GATES SONT REDÉFINIS ICI
     * ============================================================================
     *
     * AuthServiceProvider construit un Gate par ligne de la table `permissions`
     * **AU DÉMARRAGE DE L'APPLICATION**. Or, avec DatabaseTransactions, la table
     * est vidée entre deux tests : au moment où l'application démarre, les
     * permissions de ce fichier n'existent pas encore, et AUCUN Gate n'est
     * défini.
     *
     * Conséquence si l'on n'y prend pas garde : `Gate::allows()` répond faux pour
     * tout le monde, et les tests « le profil autorisé passe » échouent — non
     * parce que la règle est mauvaise, mais parce qu'il n'y a pas de règle du
     * tout. **Et les tests « le profil refusé est bloqué » passent alors pour la
     * mauvaise raison.** C'est le piège classique d'un test de sécurité : il est
     * vert quand rien ne fonctionne.
     *
     * ⚠️ La fermeture RE-INTERROGE la base à chaque appel, au lieu de capturer la
     * relation « roles » comme le fait AuthServiceProvider. Sans cela, un rôle
     * rattaché APRÈS la définition du Gate — ce que fait utilisateur() — resterait
     * invisible.
     */
    private function redefinirLesGates(): void
    {
        foreach (Permission::pluck('name') as $nom) {
            \Illuminate\Support\Facades\Gate::define($nom, function (User $user) use ($nom) {
                return $user->roles()
                    ->whereHas('permissions', fn ($q) => $q->where('name', $nom))
                    ->exists();
            });
        }
    }

    /** Un utilisateur portant un rôle muni des permissions données. */
    private function utilisateur(string $type, array $permissions, array $attributs = []): User
    {
        $role = Role::create(['name' => 'ROLE_TEST_' . strtoupper(bin2hex(random_bytes(4)))]);

        $ids = Permission::whereIn('name', $permissions)->pluck('id')->map(fn ($id) => (string) $id)->all();

        if ($ids) {
            $role->permissions()->syncWithoutDetaching($ids);
        }

        $user = User::factory()->create(array_merge(['type' => $type], $attributs));

        // ⚠️ Insertion directe dans le pivot, comme partout ailleurs dans la
        // suite (voir FarmerTableSearchTest::userWithRole) : « attach() » sur
        // cette relation produit une ligne supplémentaire à role_id nul, et
        // l'insertion échoue sur la contrainte NOT NULL.
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    // ------------------------------------------------------------------------
    // LES GESTIONNAIRES DE CHARGEMENT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI DOCUMENTE LE TROU D'ORIGINE.
     *
     * « GET /users/{user}/status » basculait l'état de n'importe quel compte
     * pour n'importe quel utilisateur connecté : la méthode n'avait pas une
     * seule ligne d'autorisation.
     *
     * @test
     */
    public function un_profil_sans_droit_ne_peut_pas_desactiver_un_gestionnaire_de_chargements(): void
    {
        $adg = User::factory()->create(['type' => 'ADG', 'is_active' => 1]);
        $conseil = $this->utilisateur('CONSEIL', ['USER EDITION']);

        $this->actingAs($conseil)
            ->get(route('backend.users.status', ['user' => $adg->id]))
            ->assertForbidden();

        $this->assertSame(1, (int) $adg->fresh()->is_active, 'Le compte a été désactivé malgré le refus.');
    }

    /**
     * ⚠️ **« USER EDITION » NE VAUT PAS « ADG EDITION », ET C'EST TOUT L'OBJET.**
     *
     * Le droit d'administration générale est très largement distribué. S'il
     * valait ouverture sur les gestionnaires de chargements, retirer
     * « ADG EDITION » au Conseil ne changerait strictement rien.
     *
     * Le test précédent le montre déjà de façon indirecte ; celui-ci le dit
     * explicitement, pour qu'un futur « assouplissement » se heurte à une
     * intention écrite plutôt qu'à un test qu'on croit redondant.
     *
     * @test
     */
    public function le_droit_d_administration_generale_ne_suffit_pas_sur_un_adg(): void
    {
        $adg = User::factory()->create(['type' => 'ADG', 'is_active' => 1]);
        $administrateurGeneral = $this->utilisateur('AUTRES', ['USER EDITION', 'DELEGUE EDITION']);

        $this->actingAs($administrateurGeneral)
            ->get(route('backend.users.status', ['user' => $adg->id]))
            ->assertForbidden();
    }

    /** @test */
    public function un_profil_muni_du_droit_desactive_toujours_un_gestionnaire_de_chargements(): void
    {
        $adg = User::factory()->create(['type' => 'ADG', 'is_active' => 1]);
        $autorise = $this->utilisateur('ADMIN', ['ADG EDITION']);

        $this->actingAs($autorise)
            ->get(route('backend.users.status', ['user' => $adg->id]))
            ->assertRedirect();

        $this->assertSame(0, (int) $adg->fresh()->is_active);
    }

    /**
     * ⚠️ LES AUTRES TYPES DE COMPTES NE DOIVENT RIEN PERDRE.
     *
     * Le durcissement ne vise que les gestionnaires de chargements. Un profil
     * qui désactive aujourd'hui un délégué doit continuer de le faire.
     *
     * @test
     */
    public function un_delegue_reste_desactivable_par_qui_en_avait_le_droit(): void
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'is_active' => 1]);
        $delegation = $this->utilisateur('DELEGATION', ['DELEGUE EDITION']);

        $this->actingAs($delegation)
            ->get(route('backend.users.status', ['user' => $delegue->id]))
            ->assertRedirect();

        $this->assertSame(0, (int) $delegue->fresh()->is_active);
    }

    /**
     * ⚠️ Le formulaire de modification est une SECONDE porte, distincte de la
     * désactivation : il est joignable par la route interne de Livewire, avec le
     * seul nom du composant, sans jamais passer par l'écran des ADG.
     *
     * @test
     */
    public function un_profil_sans_droit_ne_peut_pas_ouvrir_le_formulaire_de_modification_d_un_adg(): void
    {
        $adg = User::factory()->create(['type' => 'ADG']);
        $conseil = $this->utilisateur('CONSEIL', ['USER EDITION']);

        $this->actingAs($conseil);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);

        (new \App\Http\Livewire\Adg\EditAdg())->mount($adg);
    }

    /**
     * ⚠️ ON APPELLE mount() DIRECTEMENT, SANS PASSER PAR Livewire::test().
     *
     * Ce n'est pas un raccourci : quand mount() lève une AuthorizationException,
     * le harnais de test de Livewire s'effondre sur son propre état interne
     * (« Undefined array key "fingerprint" ») et masque l'exception d'origine
     * derrière une ErrorException. Le test passerait alors pour la mauvaise
     * raison, ou échouerait sans dire pourquoi.
     *
     * L'appel direct éprouve exactement la même ligne de code — le `authorize()`
     * de mount() — avec l'utilisateur authentifié, et rend un verdict lisible.
     *
     * @test
     */
    public function un_profil_muni_du_droit_ouvre_toujours_le_formulaire_de_modification(): void
    {
        $adg = User::factory()->create(['type' => 'ADG']);
        $autorise = $this->utilisateur('ADMIN', ['ADG EDITION']);

        $this->actingAs($autorise);

        $composant = new \App\Http\Livewire\Adg\EditAdg();
        $composant->mount($adg);

        $this->assertSame((string) $adg->id, (string) $composant->user->id);
    }

    // ------------------------------------------------------------------------
    // SIMBOX
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'écran Simbox n'avait AUCUN contrôle d'accès : il était atteignable par
     * tout utilisateur connecté qui en devinait l'adresse.
     *
     * @test
     */
    public function le_conseil_n_accede_pas_aux_informations_simbox(): void
    {
        $delegation = Delegation::factory()->create();
        $conseil = $this->utilisateur('CONSEIL', ['USER EDITION']);

        $this->actingAs($conseil)
            ->get(route('backend.simbox.index', ['delegation' => $delegation->id]))
            ->assertForbidden();
    }

    /** @test */
    public function un_profil_technique_accede_toujours_aux_informations_simbox(): void
    {
        $delegation = Delegation::factory()->create();
        $technique = $this->utilisateur('DEVELOPER', [BoCccPermissionSeeder::SIMBOX_LISTE]);

        $this->actingAs($technique)
            ->get(route('backend.simbox.index', ['delegation' => $delegation->id]))
            ->assertOk();
    }

    // ------------------------------------------------------------------------
    // LE SEEDER
    // ------------------------------------------------------------------------

    /**
     * Le seeder retire le droit au Conseil sans le retirer aux autres.
     *
     * ⚠️ C'est la moitié qui compte : supprimer la permission serait plus simple
     * et couperait l'accès à TOUT LE MONDE.
     *
     * @test
     */
    public function le_seeder_retire_le_droit_adg_au_conseil_et_le_laisse_aux_autres(): void
    {
        $adgEdition = Permission::where('name', 'ADG EDITION')->first();

        $conseil = Role::create(['name' => 'CONSEIL']);
        $autre = Role::create(['name' => 'ROLE_ADMINISTRATIF_TEST']);

        // ⚠️ (string) obligatoire : les identifiants sortent du modèle en objets
        // Uuid, et syncWithoutDetaching s'en sert comme CLÉS de tableau — ce que
        // PHP refuse (« Cannot access offset of type LazyUuidFromString »).
        $adgEdition->roles()->syncWithoutDetaching([(string) $conseil->id, (string) $autre->id]);

        $this->seed(BoCccPermissionSeeder::class);

        $this->assertDatabaseMissing('permission_role', [
            'role_id' => $conseil->id,
            'permission_id' => $adgEdition->id,
        ]);

        $this->assertDatabaseHas('permission_role', [
            'role_id' => $autre->id,
            'permission_id' => $adgEdition->id,
        ]);
    }

    /** Le seeder est idempotent : deux passages ne créent pas de doublon. */
    public function test_le_seeder_peut_etre_rejoue(): void
    {
        $this->seed(BoCccPermissionSeeder::class);
        $this->seed(BoCccPermissionSeeder::class);

        $this->assertSame(
            1,
            Permission::where('name', BoCccPermissionSeeder::SIMBOX_LISTE)->count()
        );

        $permissionId = Permission::where('name', BoCccPermissionSeeder::SIMBOX_LISTE)->value('id');

        $this->assertSame(
            DB::table('permission_role')->where('permission_id', $permissionId)->count(),
            DB::table('permission_role')->where('permission_id', $permissionId)->distinct()->count('role_id')
        );
    }
}
