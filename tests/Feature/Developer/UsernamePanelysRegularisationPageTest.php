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

    /**
     * Un délégué qui porte l'identifiant de la coopérative de test « Alyssa
     * Bridges » au lieu du sien. C'est le cas du mail du 7 octobre : 11 des 107
     * comptes concernés sont des délégués.
     */
    private function delegueACorriger(): array
    {
        $cooperative = Agribusiness::factory()->create([
            'phone' => '0707000002',
            'reference' => 'SCTEST' . mt_rand(1000, 9999),
        ]);

        $user = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $cooperative->id,
            'phone' => '0501020304',
            'username_panelys' => '2250796000001',
            'is_active' => 1,
        ]);

        return [$user, $cooperative];
    }

    /**
     * Un ADG ou un magasinier portant un identifiant PUSH. Ces profils n'ont
     * AUCUN compte de monnaie electronique rattache au systeme : toute valeur
     * ici appartient forcement a quelqu'un d'autre.
     */
    private function compteSansComptePush(string $type): User
    {
        $cooperative = Agribusiness::factory()->create([
            'phone' => '0707000003',
            'reference' => 'SCTEST' . mt_rand(1000, 9999),
        ]);

        return User::factory()->create([
            'type' => $type,
            'agribusiness_id' => $cooperative->id,
            'phone' => '0601020305',
            'username_panelys' => '2250796000001',
            'is_active' => 1,
        ]);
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
                'profil' => 'cooperative',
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
                'profil' => 'cooperative',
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
                'profil' => 'cooperative',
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

    /** @test */
    public function un_delegue_recoit_son_propre_telephone_et_non_celui_de_sa_cooperative(): void
    {
        [$delegue, $cooperative] = $this->delegueACorriger();

        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'delegue',
                'reference' => $cooperative->reference,
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ]);

        $reponse->assertOk()->assertJsonPath('profil', 'delegue');

        // C'EST LE CŒUR DE CE TEST : le délégué doit porter SON numéro, pas
        // celui de sa coopérative. Les deux règles se ressemblent dans le code
        // et sont opposées dans leurs effets — intervertir les deux mettrait
        // onze délégués sur le compte de leur structure, sans que rien ne casse
        // visiblement.
        $this->assertSame('2250501020304', $delegue->fresh()->username_panelys);
        $this->assertNotSame('2250707000002', $delegue->fresh()->username_panelys);

        $instantane = $reponse->json('instantane');
        $this->assertNotNull($instantane);
        @unlink(storage_path('app/regularisation-push/' . $instantane['nom']));
    }

    /** @test */
    public function le_profil_cooperative_ne_touche_pas_aux_delegues(): void
    {
        [$delegue, $cooperative] = $this->delegueACorriger();

        $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'cooperative',
                'reference' => $cooperative->reference,
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ])
            ->assertOk();

        $this->assertSame(
            '2250796000001',
            $delegue->fresh()->username_panelys,
            "Un profil ne doit jamais ecrire sur les comptes d'un autre profil."
        );
    }

    /** @test */
    public function l_identifiant_cible_restreint_bien_le_traitement(): void
    {
        [$delegue, ] = $this->delegueACorriger();

        // Un autre délégué, non conforme lui aussi, mais qui ne porte PAS
        // l'identifiant visé : il doit rester intact.
        $autre = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => '0601020304',
            'username_panelys' => '2250999999999',
            'is_active' => 1,
        ]);

        $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'delegue',
                'valeur' => '0796000001', // forme non prefixee, comme dans le mail
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ])
            ->assertOk();

        $this->assertSame('2250501020304', $delegue->fresh()->username_panelys);
        $this->assertSame('2250999999999', $autre->fresh()->username_panelys);
    }

    /** @test */
    public function un_profil_inconnu_est_refuse_avant_tout_appel_a_la_commande(): void
    {
        [$delegue, ] = $this->delegueACorriger();

        $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                // PISTEUR existe en base mais n'a pas de regle etablie : c'est
                // exactement le cas que la validation doit arreter. (ADG et
                // MAGASINIER ont depuis recu la leur : aucune valeur.)
                'profil' => 'pisteur',
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ])
            ->assertStatus(422);

        $this->assertSame('2250796000001', $delegue->fresh()->username_panelys);
    }

    /** @test */
    public function un_adg_voit_son_identifiant_vide_et_non_remplace(): void
    {
        $adg = $this->compteSansComptePush('ADG');

        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'adg',
                'valeur' => '0796000001',
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ]);

        $reponse->assertOk()->assertJsonPath('profil', 'adg');

        // LE POINT DE CE TEST : la colonne doit valoir NULL, pas une chaine
        // vide et surtout pas un autre numero. Un ADG n'a pas de compte PUSH ;
        // lui en attribuer un, meme le sien, serait inventer un compte qui
        // n'existe pas chez Panelys.
        $apres = $adg->fresh()->username_panelys;
        $this->assertNull($apres, "L'identifiant d'un ADG doit etre vide, pas remplace.");
    }

    /** @test */
    public function un_magasinier_suit_la_meme_regle_que_l_adg(): void
    {
        $magasinier = $this->compteSansComptePush('MAGASINIER');

        $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'magasinier',
                'valeur' => '0796000001',
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ])
            ->assertOk();

        $this->assertNull($magasinier->fresh()->username_panelys);
    }

    /** @test */
    public function le_profil_adg_ne_vide_pas_les_comptes_des_autres_profils(): void
    {
        [$delegue, ] = $this->delegueACorriger();
        $adg = $this->compteSansComptePush('ADG');

        $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'adg',
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ])
            ->assertOk();

        $this->assertNull($adg->fresh()->username_panelys);
        $this->assertSame(
            '2250796000001',
            $delegue->fresh()->username_panelys,
            "Vider les ADG ne doit pas toucher un delegue, qui lui a bien un compte PUSH."
        );
    }

    /** @test */
    public function un_adg_deja_vide_est_compte_conforme(): void
    {
        $adg = User::factory()->create([
            'type' => 'ADG',
            'username_panelys' => null,
            'is_active' => 1,
        ]);

        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'adg',
                'appliquer' => false,
            ]);

        $reponse->assertOk();
        $this->assertStringContainsString('AUCUNE valeur', $reponse->json('sortie'));
        $this->assertNull($adg->fresh()->username_panelys);
    }
}
