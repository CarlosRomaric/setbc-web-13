<?php

namespace Tests\Feature\Guide;

use App\Http\Livewire\InteractiveGuide;
use App\Models\GuideQuestion;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE VOLET AFFICHE À CHACUN CE QUI LE CONCERNE
 * ============================================================================
 *
 * La règle « qui voit quoi » est déjà verrouillée par GuideQuestionVisibilityTest.
 * Ici on vérifie que le COMPOSANT la branche bien : monté pour un utilisateur
 * donné, il rend ses questions (et leurs réponses, nécessaires à la lecture
 * vocale), et rien d'autre.
 */
class InteractiveGuideWidgetTest extends TestCase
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

    private function question(string $text, array $audiences): GuideQuestion
    {
        $q = GuideQuestion::create([
            'question' => $text,
            'answer' => 'Réponse à : ' . $text,
            'position' => 0,
            'is_active' => true,
        ]);

        foreach ($audiences as $audience) {
            $q->audiences()->create(['audience' => $audience]);
        }

        return $q;
    }

    public function test_le_volet_rend_les_questions_du_public_et_pas_les_autres(): void
    {
        $this->question('Comment enregistrer un achat ?', ['COOPERATIVE']);
        $this->question('Comment clôturer la journée ADG ?', ['ADG']);

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        Livewire::actingAs($admin)
            ->test(InteractiveGuide::class)
            ->assertSee('Comment enregistrer un achat ?')
            // La réponse voyage dans la page (données Alpine) pour la lecture vocale.
            ->assertSee('Réponse à : Comment enregistrer un achat ?')
            ->assertDontSee('Comment clôturer la journée ADG ?');
    }

    public function test_un_developer_voit_toutes_les_questions_en_apercu(): void
    {
        // Le DEVELOPER rédige le contenu : il doit pouvoir le prévisualiser en
        // entier, tous publics confondus, sans compte coopérative — avec un badge
        // « Aperçu » qui lui rappelle qu'il voit plus que chaque public réel.
        $this->question('Question coopérative', ['COOPERATIVE']);
        $this->question('Question ADG', ['ADG']);

        $dev = $this->userWithRole('DEVELOPER');

        Livewire::actingAs($dev)
            ->test(InteractiveGuide::class)
            ->assertSee('Question coopérative')
            ->assertSee('Question ADG')
            ->assertSee('Aperçu');
    }

    public function test_le_volet_ne_rend_rien_sans_question_visible(): void
    {
        // Un admin coopérative, mais aucune question publiée pour son public :
        // le volet ne doit pas apparaître (pas de bulle vide).
        $this->question('Question réservée aux ADG', ['ADG']);

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        Livewire::actingAs($admin)
            ->test(InteractiveGuide::class)
            ->assertDontSee("Besoin d'aide")
            ->assertDontSee('Question réservée aux ADG');
    }

    // ------------------------------------------------------------------------
    // LE CHAMP DE RECHERCHE N'APPARAÎT QUE QUAND IL SERT
    // ------------------------------------------------------------------------
    //
    // Un champ « Rechercher » au-dessus de 2 ou 3 questions serait du bruit : on
    // ne l'affiche qu'à partir de 6 questions (là où le défilement commence). Le
    // filtrage lui-même est en JavaScript côté navigateur (non testable ici) ;
    // on verrouille donc seulement la DÉCISION de seuil, via la présence du champ.

    public function test_la_recherche_apparait_au_dela_de_cinq_questions(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->question("Question coopérative $i", ['COOPERATIVE']);
        }

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        Livewire::actingAs($admin)
            ->test(InteractiveGuide::class)
            // On cible le placeholder : il n'existe que dans l'input, contrairement à
            // « data-guide-search » qui apparaît aussi dans le script (querySelector).
            ->assertSee('Rechercher une question');
    }

    public function test_la_recherche_est_absente_sur_une_liste_courte(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->question("Question coopérative $i", ['COOPERATIVE']);
        }

        $admin = $this->userWithRole('ADMIN. COOPERATIVE');

        Livewire::actingAs($admin)
            ->test(InteractiveGuide::class)
            ->assertSee('Question coopérative 1')       // le volet est bien rendu…
            ->assertDontSee('Rechercher une question'); // …mais sans champ de recherche
    }
}
