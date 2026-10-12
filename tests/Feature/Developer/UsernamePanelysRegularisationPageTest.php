<?php

namespace Tests\Feature\Developer;

use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * L'écran /developer/username-panelys lance une commande qui RÉÉCRIT des numéros
 * PUSH. Ce qui est testé ici n'est donc pas l'affichage, c'est la frontière entre
 * « montrer » et « écrire ».
 *
 * Trois choses sont vérifiées, dans cet ordre d'importance :
 *
 *   1. que personne d'autre qu'un développeur n'atteigne l'écran ;
 *   2. que la simulation ne modifie RIEN en base — c'est le mode par défaut, et
 *      celui qu'on utilisera cent fois avant la première écriture ;
 *   3. qu'aucune écriture ne passe sans la phrase de confirmation, puisque
 *      Artisan::call() saute la question posée par la commande en console.
 *
 * Le point 3 est le cœur du dispositif : si la phrase cessait d'être contrôlée,
 * l'écran écrirait sur simple clic, sans qu'aucun test ne tombe au rouge
 * ailleurs — la commande, elle, continuerait de se comporter correctement.
 */
class UsernamePanelysRegularisationPageTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Un compte COOPERATIVE dont le numéro PUSH n'est pas celui de sa
     * coopérative : exactement le cas que la commande doit corriger.
     */
    private function compteACorriger(): array
    {
        $cooperative = Agribusiness::factory()->create([
            'phone' => '0707000001',
            'reference' => 'SCTEST' . mt_rand(1000, 9999),
        ]);

        $user = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $cooperative->id,
            'username_panelys' => '2250796000001', // le numéro de la coopérative de test
            'is_active' => 1,
        ]);

        return [$user, $cooperative];
    }

    private function developpeur(): User
    {
        $user = User::factory()->create(['is_active' => 1]);
        $role = Role::firstOrCreate(['name' => 'developer']);

        // Pivot maison role_user (pas Spatie), comme dans LoginTest.
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    /** @test */
    public function un_compte_sans_role_developpeur_n_atteint_pas_l_ecran(): void
    {
        $simpleUtilisateur = User::factory()->create(['is_active' => 1]);

        $this->actingAs($simpleUtilisateur)
            ->get(route('developer.username-panelys'))
            ->assertForbidden();
    }

    /** @test */
    public function un_visiteur_non_connecte_est_renvoye_a_la_connexion(): void
    {
        $this->get(route('developer.username-panelys'))->assertRedirect();
    }

    /** @test */
    public function l_ecran_s_affiche_pour_un_developpeur(): void
    {
        $this->actingAs($this->developpeur())
            ->get(route('developer.username-panelys'))
            ->assertOk()
            ->assertSee('Identifiants Panelys')
            ->assertSee('REGULARISER');
    }

    /** @test */
    public function la_simulation_rend_le_rapport_sans_rien_modifier(): void
    {
        [$user, $cooperative] = $this->compteACorriger();

        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'reference' => $cooperative->reference,
                'appliquer' => false,
            ]);

        $reponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('applique', false)
            ->assertJsonPath('instantane', null);

        // Le rapport doit porter la trace de la simulation, sinon l'utilisateur
        // croira avoir écrit.
        $this->assertStringContainsString('SIMULATION', $reponse->json('sortie'));

        $this->assertSame(
            '2250796000001',
            $user->fresh()->username_panelys,
            "La simulation ne doit JAMAIS toucher à la base."
        );
    }

    /** @test */
    public function l_ecriture_est_refusee_sans_la_phrase_de_confirmation(): void
    {
        [$user, $cooperative] = $this->compteACorriger();

        $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'reference' => $cooperative->reference,
                'appliquer' => true,
                'confirmation' => 'oui',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(
            '2250796000001',
            $user->fresh()->username_panelys,
            "Une confirmation erronée ne doit laisser passer aucune écriture."
        );
    }

    /** @test */
    public function l_ecriture_avec_la_phrase_corrige_le_compte_et_produit_un_instantane(): void
    {
        [$user, $cooperative] = $this->compteACorriger();

        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'reference' => $cooperative->reference,
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ]);

        $reponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('applique', true);

        $this->assertSame(
            '2250707000001',
            $user->fresh()->username_panelys,
            "Le compte doit porter 225 + le telephone de sa cooperative."
        );

        // L'instantané est le seul retour arrière possible : il doit exister et
        // contenir la valeur d'AVANT, sans quoi l'écran promet un filet qu'il
        // n'a pas tendu.
        $instantane = $reponse->json('instantane');
        $this->assertNotNull($instantane, "L'ecriture doit produire un instantane.");

        $chemin = storage_path('app/regularisation-push/' . $instantane['nom']);
        $this->assertFileExists($chemin);

        $contenu = file_get_contents($chemin);
        $this->assertStringContainsString('2250796000001', $contenu);
        $this->assertStringContainsString('2250707000001', $contenu);

        @unlink($chemin);
    }

    /** @test */
    public function le_telechargement_refuse_un_nom_qui_ne_designe_pas_un_instantane(): void
    {
        $this->actingAs($this->developpeur())
            ->get(route('developer.username-panelys.instantane', 'inexistant.csv'))
            ->assertNotFound();
    }
}
