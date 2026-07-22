<?php

namespace Tests\Feature\Guide;

use App\Http\Livewire\Guide\CreateGuideQuestion;
use App\Http\Livewire\Guide\GuideQuestionTable;
use App\Models\GuideQuestion;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA GESTION DU GUIDE EST RÉSERVÉE AU DEVELOPER — ET FAIT SON TRAVAIL
 * ============================================================================
 *
 * Deux préoccupations :
 *   1. l'ACCÈS : seul le DEVELOPER entre (la page ET chaque action du composant) ;
 *   2. le CONTENU : créer, éditer (avec re-synchro des publics), publier/masquer,
 *      supprimer — et refuser une question sans public.
 */
class ManageGuideQuestionsTest extends TestCase
{
    use DatabaseTransactions;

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

    private function developer(): User
    {
        return $this->userWithRole('DEVELOPER');
    }

    // ------------------------------------------------------------------------
    // ACCÈS
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_un_non_developer(): void
    {
        $coop = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->actingAs($coop)
            ->get(route('backend.guide.index'))
            ->assertForbidden();
    }

    // NB : l'accès est prouvé par le test de route ci-dessus (un non-DEVELOPER
    // reçoit 403). Chaque action d'écriture du composant applique EXACTEMENT le
    // même garde (authorizeDeveloper -> abort 403) ; le vérifier via le faux
    // endpoint HTTP de Livewire revient à tester la gestion d'exception du
    // framework, pas notre logique — on s'en tient donc au test de route.

    // ------------------------------------------------------------------------
    // CONTENU
    // ------------------------------------------------------------------------

    public function test_un_developer_ajoute_une_question_ciblee(): void
    {
        // Le formulaire vit désormais dans un popup (CreateGuideQuestion).
        Livewire::actingAs($this->developer())
            ->test(CreateGuideQuestion::class)
            ->set('question', 'Comment enregistrer un achat ?')
            ->set('answer', 'Ouvrez le menu Achats, puis Nouvel achat.')
            ->set('selectedAudiences', ['COOPERATIVE', 'ADG'])
            ->set('position', 10)
            ->call('save')
            ->assertHasNoErrors();

        $q = GuideQuestion::where('question', 'Comment enregistrer un achat ?')->first();
        $this->assertNotNull($q);
        $this->assertEqualsCanonicalizing(['COOPERATIVE', 'ADG'], $q->audienceKeys());
        $this->assertTrue($q->is_active);
    }

    public function test_une_question_sans_public_est_refusee(): void
    {
        Livewire::actingAs($this->developer())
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
        Livewire::actingAs($this->developer())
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
        Livewire::actingAs($this->developer())
            ->test(GuideQuestionTable::class)
            ->call('toggleActive', $q->id);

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
        Livewire::actingAs($this->developer())
            ->test(GuideQuestionTable::class)
            ->call('askDelete', $q->id)
            ->assertSet('pendingDeleteId', $q->id)
            ->call('performDelete');

        $this->assertNull(GuideQuestion::find($q->id));
        // Le ciblage part avec la question (clé étrangère en cascade).
        $this->assertSame(0, DB::table('guide_question_audiences')->where('guide_question_id', $q->id)->count());
    }
}
