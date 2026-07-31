<?php

namespace Tests\Feature\Guide;

use App\Http\Livewire\InteractiveGuide;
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
 *  LE VOLET AFFICHE À CHACUN CE QUI LE CONCERNE
 * ============================================================================
 *
 * La règle « qui voit quoi » est déjà verrouillée par GuideQuestionVisibilityTest.
 * Ici on vérifie que le COMPOSANT la branche bien : monté pour un utilisateur
 * donné, il rend ses questions (et leurs réponses, nécessaires à la lecture
 * vocale), et rien d'autre. On vérifie aussi la PORTE d'affichage (canSee), qui
 * dépend désormais des permissions GUIDE CONSULTATION / GUIDE GESTION.
 */
class InteractiveGuideWidgetTest extends TestCase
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

    public function test_un_gestionnaire_voit_toutes_les_questions_en_apercu(): void
    {
        // Le gestionnaire (permission GUIDE GESTION) rédige le contenu : il doit
        // pouvoir le prévisualiser en entier, tous publics confondus, sans compte
        // coopérative — avec un badge « Aperçu » qui lui rappelle qu'il voit plus
        // que chaque public réel.
        $this->question('Question coopérative', ['COOPERATIVE']);
        $this->question('Question ADG', ['ADG']);

        $manager = $this->userWithRole('DEVELOPER');
        $this->grantGuidePermission($manager, GuideAudience::PERMISSION_MANAGE);

        Livewire::actingAs($manager)
            ->test(InteractiveGuide::class)
            ->assertSee('Question coopérative')
            ->assertSee('Question ADG')
            ->assertSee('Aperçu');
    }

    public function test_l_apercu_se_met_a_jour_quand_le_contenu_change(): void
    {
        // Le volet écoute « refreshList » (émis par les écrans de gestion après
        // ajout/édition/suppression) et se re-rend : l'aperçu du rédacteur reflète
        // le changement sans recharger la page.
        $manager = $this->userWithRole('DEVELOPER');
        $this->grantGuidePermission($manager, GuideAudience::PERMISSION_MANAGE);

        $component = Livewire::actingAs($manager)
            ->test(InteractiveGuide::class)
            ->assertDontSee('Question ajoutée en direct');

        // La question est créée « ailleurs » ; on simule le signal de rafraîchissement.
        $this->question('Question ajoutée en direct', ['COOPERATIVE']);

        $component->emit('refreshList')
            ->assertSee('Question ajoutée en direct');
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

    // ------------------------------------------------------------------------
    // LA PORTE D'AFFICHAGE DÉPEND DE LA PERMISSION DE CONSULTATION
    // ------------------------------------------------------------------------
    //
    // canSee décide si on MONTE le volet (le layout l'entoure de ce test). Ce
    // n'est plus le rôle en dur : il faut la permission GUIDE CONSULTATION (ou
    // GUIDE GESTION, pour l'aperçu du rédacteur).

    public function test_le_volet_est_masque_sans_permission_de_consultation(): void
    {
        // Un délégué n'a aucune permission du guide (et le seeder ne lui en donne
        // jamais) : la porte reste fermée, de façon déterministe.
        $delegue = $this->userWithRole('DELEGUE');

        $this->assertFalse(GuideAudience::canSee($delegue));
    }

    public function test_le_volet_est_visible_avec_la_permission_de_consultation(): void
    {
        $coop = $this->userWithRole('ADMIN. COOPERATIVE');
        $this->grantGuidePermission($coop, GuideAudience::PERMISSION_CONSULT);

        $this->assertTrue(GuideAudience::canSee($coop));
    }
}
