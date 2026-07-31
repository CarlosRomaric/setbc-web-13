<?php

namespace Tests\Feature\Guide;

use App\Models\GuideQuestion;
use App\Models\Role;
use App\Models\User;
use App\Support\GuideAudience;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE GUIDE MONTRE À CHACUN CE QUI LE CONCERNE
 * ============================================================================
 *
 * Le cœur du guide, c'est le CIBLAGE : un admin coopérative ne doit pas voir les
 * questions réservées aux ADG, et inversement. Une réponse affichée au mauvais
 * public serait au mieux inutile, au pire trompeuse.
 *
 * Ce fichier verrouille la règle « qui voit quoi », telle que l'appliquera le
 * volet d'affichage :
 *
 *     GuideQuestion::active()
 *         ->forAudiences(GuideAudience::forUser($user))
 *         ->ordered()->get()
 *
 * On teste la logique, pas l'écran : ni HTTP ni Livewire ici. Si cette règle est
 * juste, l'affichage n'a plus qu'à la suivre.
 *
 * Tourne sur MySQL setbc_testing, isolé par transaction — comme toute la suite.
 */
class GuideQuestionVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    /** Crée un utilisateur portant un rôle donné (pivot maison role_user). */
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

    /** Fabrique une question ciblée sur un ou plusieurs publics. */
    private function question(string $text, array $audiences, bool $active = true, int $position = 0): GuideQuestion
    {
        $q = GuideQuestion::create([
            'question' => $text,
            'answer' => 'Réponse à : ' . $text,
            'position' => $position,
            'is_active' => $active,
        ]);

        foreach ($audiences as $audience) {
            $q->audiences()->create(['audience' => $audience]);
        }

        return $q;
    }

    /** Ce que le volet chargera pour un utilisateur donné. */
    private function visibleFor(User $user): array
    {
        return GuideQuestion::query()
            ->active()
            ->forAudiences(GuideAudience::forUser($user))
            ->ordered()
            ->pluck('question')
            ->all();
    }

    // ------------------------------------------------------------------------

    public function test_un_admin_cooperative_ne_voit_que_les_questions_cooperative(): void
    {
        $this->question('Comment enregistrer un achat ?', ['COOPERATIVE']);
        $this->question('Comment clôturer la journée ADG ?', ['ADG']);

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->assertSame(
            ['Comment enregistrer un achat ?'],
            $this->visibleFor($admin)
        );
    }

    public function test_un_adg_ne_voit_que_les_questions_adg(): void
    {
        $this->question('Comment enregistrer un achat ?', ['COOPERATIVE']);
        $this->question('Comment clôturer la journée ADG ?', ['ADG']);

        $adg = $this->userWithRole('ADG');

        $this->assertSame(
            ['Comment clôturer la journée ADG ?'],
            $this->visibleFor($adg)
        );
    }

    public function test_une_question_multi_public_est_vue_par_les_deux(): void
    {
        // C'est tout l'intérêt du « plusieurs audiences » : on rédige une fois.
        $this->question('Comment changer mon mot de passe ?', ['COOPERATIVE', 'ADG']);

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');
        $adg = $this->userWithRole('ADG');

        $this->assertContains('Comment changer mon mot de passe ?', $this->visibleFor($admin));
        $this->assertContains('Comment changer mon mot de passe ?', $this->visibleFor($adg));
    }

    public function test_une_question_inactive_n_apparait_pour_personne(): void
    {
        $this->question('Brouillon non publié', ['COOPERATIVE'], active: false);

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->assertSame([], $this->visibleFor($admin));
    }

    public function test_les_questions_sont_rendues_dans_l_ordre_de_position(): void
    {
        $this->question('Troisième', ['COOPERATIVE'], position: 30);
        $this->question('Première', ['COOPERATIVE'], position: 10);
        $this->question('Deuxième', ['COOPERATIVE'], position: 20);

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->assertSame(['Première', 'Deuxième', 'Troisième'], $this->visibleFor($admin));
    }

    public function test_un_profil_hors_cible_n_appartient_a_aucun_public(): void
    {
        // Un délégué n'est ni admin coop ni ADG : il ne relève d'aucun public du
        // guide, et le volet ne s'affichera donc pas pour lui.
        $this->question('Comment enregistrer un achat ?', ['COOPERATIVE']);

        $delegue = $this->userWithRole('DELEGUE');

        $this->assertSame([], GuideAudience::forUser($delegue));
        $this->assertFalse(GuideAudience::isAudience($delegue));
        $this->assertSame([], $this->visibleFor($delegue));
    }
}
