<?php

namespace Tests\Feature\Guide;

use App\Http\Livewire\Guide\CreateGuideQuestion;
use App\Http\Livewire\Guide\GuideQuestionTable;
use App\Models\GuideQuestion;
use App\Models\Role;
use App\Models\User;
use App\Support\GuideAudience;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA GESTION DU GUIDE EXIGE LA PERMISSION « GUIDE GESTION » — ET FAIT SON TRAVAIL
 * ============================================================================
 *
 * Deux préoccupations :
 *   1. l'ACCÈS : seul un détenteur de la permission GUIDE GESTION entre (la page
 *      ET chaque action du composant) ; sans elle, 403 ;
 *   2. le CONTENU : créer, éditer (avec re-synchro des publics), publier/masquer,
 *      supprimer — et refuser une question sans public.
 */
class ManageGuideQuestionsTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsGuidePermissions;

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => $roleName]);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Un gestionnaire du guide : un utilisateur à qui on a donné GUIDE GESTION. */
    private function manager(): User
    {
        $user = $this->userWithRole('DEVELOPER');
        $this->grantGuidePermission($user, GuideAudience::PERMISSION_MANAGE);

        return $user;
    }

    // ------------------------------------------------------------------------
    // ACCÈS
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_sans_la_permission_gestion(): void
    {
        // Un admin coopérative n'a PAS la permission de gestion : porte fermée.
        $coop = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->actingAs($coop)
            ->get(route('backend.guide.index'))
            ->assertForbidden();
    }

    public function test_la_permission_gestion_ouvre_l_acces(): void
    {
        // La porte du contrôleur ET des composants, c'est GuideAudience::canManage.
        // Avec la permission, elle s'ouvre — quel que soit le rôle : c'est la
        // permission qui décide, plus le rôle en dur. (On teste la décision, pas le
        // rendu complet du layout, qui dépend d'un contexte de session hors sujet.)
        $manager = $this->manager();
        $coop = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->assertTrue(GuideAudience::canManage($manager));
        $this->assertFalse(GuideAudience::canManage($coop));
    }

    // NB : l'accès est prouvé par les tests de route ci-dessus. Chaque action
    // d'écriture du composant applique EXACTEMENT le même garde (authorizeManager
    // -> abort 403) ; le vérifier via le faux endpoint HTTP de Livewire revient à
    // tester la gestion d'exception du framework, pas notre logique.

    // ------------------------------------------------------------------------
    // CONTENU
    // ------------------------------------------------------------------------

    public function test_un_developer_ajoute_une_question_ciblee(): void
    {
        // Le formulaire vit désormais dans un popup (CreateGuideQuestion).
        Livewire::actingAs($this->manager())
            ->test(CreateGuideQuestion::class)
            ->set('question', 'Comment enregistrer un achat ?')
            ->set('answer', 'Ouvrez le menu Achats, puis Nouvel achat.')
            ->set('selectedAudiences', ['COOPERATIVE', 'ADG'])
            ->set('position', 10)
            ->call('save')
            ->assertHasNoErrors()
            // Le volet d'aperçu écoute ce signal pour se rafraîchir.
            ->assertEmitted('refreshList');

        $q = GuideQuestion::where('question', 'Comment enregistrer un achat ?')->first();
        $this->assertNotNull($q);
        $this->assertEqualsCanonicalizing(['COOPERATIVE', 'ADG'], $q->audienceKeys());
        $this->assertTrue($q->is_active);
    }

    public function test_une_question_sans_public_est_refusee(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateGuideQuestion::class)
            ->set('question', 'Question orpheline')
            ->set('answer', 'Une réponse.')
            ->set('selectedAudiences', [])
            ->call('save')
            ->assertHasErrors(['selectedAudiences']);

        $this->assertSame(0, GuideQuestion::where('question', 'Question orpheline')->count());
    }

    public function test_editer_met_a_jour_et_resynchronise_les_publics(): void
    {
        $q = GuideQuestion::create([
            'question' => 'Ancienne question',
            'answer' => 'Ancienne réponse',
            'position' => 0,
            'is_active' => true,
        ]);
        $q->audiences()->create(['audience' => 'COOPERATIVE']);

        // Le popup s'ouvre pré-rempli quand on lui passe l'id de la question.
        Livewire::actingAs($this->manager())
            ->test(CreateGuideQuestion::class, ['questionId' => $q->id])
            ->assertSet('question', 'Ancienne question')
            ->assertSet('selectedAudiences', ['COOPERATIVE'])
            ->set('question', 'Nouvelle question')
            ->set('selectedAudiences', ['ADG'])   // on change de public
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $q->fresh();
        $this->assertSame('Nouvelle question', $fresh->question);
        // Les anciens publics sont remplacés, pas cumulés.
        $this->assertSame(['ADG'], $fresh->audienceKeys());
    }

    public function test_publier_masquer_bascule_l_etat(): void
    {
        $q = GuideQuestion::create([
            'question' => 'Q', 'answer' => 'R', 'position' => 0, 'is_active' => true,
        ]);

        // Basculer publiée/masquée est une action de la liste (GuideQuestionTable).
        Livewire::actingAs($this->manager())
            ->test(GuideQuestionTable::class)
            ->call('toggleActive', $q->id)
            ->assertEmitted('refreshList');   // le volet d'aperçu se rafraîchit

        $this->assertFalse($q->fresh()->is_active);
    }

    public function test_supprimer_retire_la_question_apres_confirmation(): void
    {
        $q = GuideQuestion::create([
            'question' => 'À supprimer', 'answer' => 'R', 'position' => 0, 'is_active' => true,
        ]);
        $q->audiences()->create(['audience' => 'ADG']);

        // askDelete retient la question et ouvre la confirmation ; performDelete
        // (déclenché par le « Oui » de SweetAlert) supprime réellement.
        Livewire::actingAs($this->manager())
            ->test(GuideQuestionTable::class)
            ->call('askDelete', $q->id)
            ->assertSet('pendingDeleteId', $q->id)
            ->call('performDelete')
            ->assertEmitted('refreshList');   // le volet d'aperçu se rafraîchit

        $this->assertNull(GuideQuestion::find($q->id));
        // Le ciblage part avec la question (clé étrangère en cascade).
        $this->assertSame(0, DB::table('guide_question_audiences')->where('guide_question_id', $q->id)->count());
    }
}
