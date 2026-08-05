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

    /**
     * La réponse est rendue en HTML, pas échappée : sans ça, le lecteur verrait
     * « &lt;strong&gt; » au lieu du gras.
     */
    public function test_la_mise_en_forme_est_rendue_et_non_echappee(): void
    {
        $q = GuideQuestion::create([
            'question' => 'Question mise en forme',
            'answer' => '<p>Voici <strong>l\'essentiel</strong></p><ul><li>Un point</li></ul>',
            'position' => 0,
            'is_active' => true,
        ]);
        $q->audiences()->create(['audience' => 'COOPERATIVE']);

        // assertSeeHtml compare le HTML BRUT du rendu ; assertSee, lui, échapperait
        // la valeur cherchée et ne dirait donc rien d'utile ici.
        Livewire::actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->test(InteractiveGuide::class)
            ->assertSeeHtml('<strong>')
            ->assertSeeHtml('<li>Un point</li>')
            ->assertDontSeeHtml('&lt;strong&gt;');
    }

    /**
     * ⚠️ SECONDE BARRIÈRE. Le nettoyage a lieu à l'enregistrement, mais une ligne
     * peut arriver autrement — insertion directe en base, import, ancienne
     * commande. L'affichage re-nettoie, pour que la règle « on n'affiche jamais de
     * HTML non vérifié » ne souffre aucune exception.
     */
    public function test_un_script_glisse_directement_en_base_n_est_pas_rendu(): void
    {
        $q = GuideQuestion::create([
            'question' => 'Question piégée',
            'answer' => '<p>Bonjour</p><script>alert(1)</script>',
            'position' => 0,
            'is_active' => true,
        ]);
        $q->audiences()->create(['audience' => 'COOPERATIVE']);

        Livewire::actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->test(InteractiveGuide::class)
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSee('Bonjour');
    }

    /**
     * Une ancienne réponse en texte brut garde ses sauts de ligne : ils deviennent
     * des paragraphes. Sans cette conversion, tout s'écraserait sur une ligne, la
     * CSS qui gérait ça (white-space: pre-line) ayant été retirée.
     */
    public function test_une_ancienne_reponse_en_texte_brut_reste_lisible(): void
    {
        $q = GuideQuestion::create([
            'question' => 'Question ancienne',
            'answer' => "Première ligne\n\nSecond paragraphe",
            'position' => 0,
            'is_active' => true,
        ]);
        $q->audiences()->create(['audience' => 'COOPERATIVE']);

        Livewire::actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->test(InteractiveGuide::class)
            ->assertSeeHtml('<p>Première ligne</p>')
            ->assertSeeHtml('<p>Second paragraphe</p>');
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
            // ⚠️ On vise l'aria-label du bouton, et non son texte.
            //
            // Deux raisons. D'abord, « assertDontSee("Besoin d'aide") » — ce qui
            // était écrit ici — échappe l'apostrophe et cherchait « Besoin
            // d&#039;aide », qui n'apparaît nulle part : l'assertion passait
            // TOUJOURS, bouton affiché ou non. Elle ne surveillait rien.
            //
            // Ensuite, le bloc <style> du volet est rendu même quand le bouton ne
            // l'est pas, et il parle du libellé : chercher la phrase la trouverait
            // dans un commentaire CSS. L'aria-label, lui, n'existe QUE sur le bouton.
            ->assertDontSeeHtml('aria-label="Ouvrir le guide d\'aide"')
            ->assertDontSee('Question réservée aux ADG');
    }

    /**
     * Le bouton flottant n'affiche que son icône ; « Besoin d'aide ? » se déplie au
     * survol. C'est de la CSS (.guide-fab-label, largeur ramenée à zéro au repos),
     * et le texte RESTE dans la page.
     *
     * Ce test verrouille ce choix. Quelqu'un qui voudrait « nettoyer » en
     * supprimant le libellé — puisqu'il ne se voit pas — retirerait du même coup
     * ce qui s'affiche au survol, et le seul texte que la recherche du navigateur
     * peut trouver. On ne saurait qu'après coup, en le constatant à l'écran.
     */
    public function test_le_libelle_du_bouton_flottant_reste_dans_la_page(): void
    {
        $this->question('Comment enregistrer un achat ?', ['COOPERATIVE']);

        Livewire::actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->test(InteractiveGuide::class)
            // La classe est le support du repli/dépliage : sans elle, le libellé
            // serait de nouveau visible en permanence.
            // ⚠️ On cherche le SPAN COMPLET, pas la phrase seule. Le bloc <style> du
            // volet parle du libellé : une recherche sur « Besoin d'aide » passerait
            // grâce à un commentaire CSS, même si le span avait disparu.
            //
            // ⚠️ assertSeeHtml et non assertSee : assertSee échappe ce qu'on lui
            // donne et chercherait « Besoin d&#039;aide », introuvable — le Blade
            // écrit l'apostrophe telle quelle.
            ->assertSeeHtml('<span class="guide-fab-label">Besoin d\'aide&nbsp;?</span>')
            // Cette chaîne-ci est celle que surveille le test « ne rend rien sans
            // question visible ». En l'affirmant PRÉSENTE ici, on prouve qu'elle
            // existe vraiment — sans quoi son absence là-bas ne prouverait rien.
            ->assertSeeHtml('aria-label="Ouvrir le guide d\'aide"');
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
