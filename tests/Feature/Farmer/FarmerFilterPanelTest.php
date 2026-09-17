<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\AdvancedFarmerFilter;
use App\Http\Livewire\Farmer\FarmerTable;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA CAMPAGNE ET LA PÉRIODE ONT QUITTÉ LE MENU DU TABLEAU
 * ============================================================================
 *
 * Elles vivaient dans le menu déroulant « Filtres » du socle, à l'écart des
 * critères nommés du panneau de recherche. L'utilisateur avait deux endroits à
 * penser pour une seule question.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS GARDENT — ET POURQUOI AUCUNE ERREUR NE LES REMPLACERAIT
 * ----------------------------------------------------------------------------
 *
 *  1. LE PANNEAU ÉMET LES BONNES CLÉS. FarmerTable lit year_id, activity_start
 *     et activity_end. Une clé renommée d'un seul côté ne lève RIEN : le filtre
 *     est simplement ignoré, et l'écran affiche un périmètre plus large que
 *     celui demandé — sans le dire.
 *
 *  2. LE TABLEAU NE REDÉCLARE AUCUN FILTRE. Le socle réaffiche son menu dès que
 *     filters() rend une seule entrée. La double saisie reviendrait alors sans
 *     que rien ne casse.
 */
class FarmerFilterPanelTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::factory()->create(['type' => 'AUTRES']);
    }

    /** @test */
    public function le_tableau_ne_propose_plus_aucun_filtre_de_socle(): void
    {
        $this->assertSame(
            [],
            (new FarmerTable())->filters(),
            'Une seule entree ici et le menu deroulant « Filtres » revient dans le tableau.'
        );
    }

    /** @test */
    public function le_panneau_traduit_la_campagne_et_la_periode_vers_les_cles_du_tableau(): void
    {
        Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->call('addFilter', 'campagne')
            ->call('addFilter', 'periode')
            ->set('filterValues.campagne', FarmerTable::TOUTES_CAMPAGNES)
            ->set('filterValues.periode.du', '2025-11-01')
            ->set('filterValues.periode.au', '2025-11-30')
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', [
                'year_id' => FarmerTable::TOUTES_CAMPAGNES,
                'activity_start' => '2025-11-01',
                'activity_end' => '2025-11-30',
            ]);
    }

    /**
     * La periode compte pour UN SEUL critere. Ses deux dates partagent une
     * carte : les compter separement atteindrait le plafond de quatre avec une
     * campagne et un nom, alors que c'est le matricule et le nom qu'on vient
     * chercher sur cet ecran.
     */
    /** @test */
    public function la_periode_n_occupe_qu_un_seul_des_quatre_criteres(): void
    {
        $panneau = Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->call('addFilter', 'campagne')
            ->call('addFilter', 'periode')
            ->call('addFilter', 'matricule')
            ->call('addFilter', 'nom');

        $this->assertSame(
            ['campagne', 'periode', 'matricule', 'nom'],
            $panneau->get('activeFilters')
        );

        // La periode est initialisee en TABLEAU, pas en chaine vide : sinon
        // « filterValues.periode.du » n'aurait nulle part ou ecrire.
        $this->assertSame(['du' => '', 'au' => ''], $panneau->get('filterValues')['periode']);
    }

    /**
     * Un critere jamais ajoute n'emet aucune cle — et c'est CE SILENCE qui fait
     * retomber le tableau sur la campagne de la session.
     */
    /** @test */
    public function un_critere_non_ajoute_n_emet_aucune_cle(): void
    {
        Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->call('addFilter', 'nom')
            ->set('filterValues.nom', 'YAO')
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', ['nom' => 'YAO']);
    }

    /**
     * ⚠️ « Réinitialiser » rend l'écran tel qu'on l'a trouvé en arrivant : la
     * campagne de la session, pas l'historique complet. Repartir sur « toutes
     * les campagnes » ferait porter chaque remise à zéro sur plus d'un million
     * de fiches.
     */
    /** @test */
    public function reinitialiser_ramene_la_campagne_par_defaut(): void
    {
        Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->call('addFilter', 'campagne')
            ->set('filterValues.campagne', FarmerTable::TOUTES_CAMPAGNES)
            ->call('resetFilters')
            ->assertSet('activeFilters', [])
            ->assertSet('filterValues', [])
            ->assertEmitted('resetFarmerTable');
    }

    /**
     * ============================================================================
     *  LA PERIODE EST SUBORDONNEE A LA CAMPAGNE
     * ============================================================================
     *
     * Regle arretee avec le tech lead : on ne choisit une periode QUE si l'on a
     * d'abord choisi la campagne comme critere.
     *
     * ⚠️ CE N'EST PAS UNE CONTRAINTE D'ECRAN, c'est le sens meme de la periode.
     * « Du 01/01/2024 au 01/06/2024 » ne designe pas les memes achats selon la
     * campagne, et une campagne peut parfaitement ne pas recouvrir cette fenetre
     * — c'est precisement ce qui a produit la capture de QA.
     *
     * @test
     */
    public function la_periode_est_refusee_tant_que_la_campagne_n_est_pas_choisie(): void
    {
        $panneau = Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->call('addFilter', 'periode');

        $this->assertSame([], $panneau->get('activeFilters'));

        // Avec la campagne, elle s'ouvre.
        $panneau->call('addFilter', 'campagne')->call('addFilter', 'periode');

        $this->assertSame(['campagne', 'periode'], $panneau->get('activeFilters'));
    }

    /**
     * ⚠️ RETIRER LA CAMPAGNE EMPORTE LA PERIODE. La laisser seule afficherait une
     * carte de dates qui ne serait plus appliquee : un critere visible et sans
     * effet, soit exactement le genre de panne muette que ce lot corrige.
     *
     * @test
     */
    public function retirer_la_campagne_retire_aussi_la_periode(): void
    {
        $panneau = Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->call('addFilter', 'campagne')
            ->call('addFilter', 'periode')
            ->call('addFilter', 'nom')
            ->call('removeFilter', 'campagne');

        $this->assertSame(['nom'], $panneau->get('activeFilters'));
        $this->assertArrayNotHasKey('periode', $panneau->get('filterValues'));
    }

    /**
     * ⚠️ LE MENU N'EST QUE LA MOITIE VISIBLE DE LA REGLE. Une requete Livewire se
     * forge a la main : sans ce rempart, des dates pourraient etre emises sans
     * campagne et produire un filtre que personne n'a choisi.
     *
     * @test
     */
    public function des_dates_forgees_sans_campagne_ne_sont_pas_emises(): void
    {
        Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->set('activeFilters', ['nom'])
            ->set('filterValues', [
                'nom' => 'YAO',
                'periode' => ['du' => '2024-01-01', 'au' => '2024-06-01'],
            ])
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', ['nom' => 'YAO']);
    }

    /**
     * ============================================================================
     *  UNE LISTE VIDE DOIT DIRE POURQUOI
     * ============================================================================
     *
     * Une periode qui ne rencontre pas la campagne rend desormais zero ligne, au
     * lieu de les rendre toutes comme le faisait l'ecran en QA.
     *
     * ⚠️ CE TEST GARDE LE MESSAGE, PAS LE FILTRE. Sans lui, on aurait remplace
     * une reponse fausse par une reponse muette : « Aucun element trouve » sur un
     * ecran qui en affichait 116 juste avant se lit comme une panne, et envoie
     * chercher l'erreur au mauvais endroit.
     *
     * @test
     */
    public function une_periode_hors_campagne_explique_la_liste_vide(): void
    {
        $campagne = Year::factory()->create([
            'year_start_at' => '2026-03-01',
            'year_end_at' => '2026-08-31',
        ]);

        $ecran = Livewire::actingAs($this->admin())
            ->test(FarmerTable::class)
            ->set('advancedFilters', [
                'year_id' => (string) $campagne->id,
                'activity_start' => '2024-01-01',
                'activity_end' => '2024-06-01',
            ]);

        $ecran->instance()->query();

        $this->assertStringContainsString(
            'en dehors de la campagne',
            $ecran->instance()->emptyMessage
        );
    }

    /**
     * L'option vide porte le nom de la campagne appliquée par défaut. Sans ce
     * libellé, l'utilisateur ne sait pas sur quelle campagne il lit sa liste.
     */
    /** @test */
    public function la_liste_des_campagnes_annonce_le_defaut_et_l_historique(): void
    {
        $options = Livewire::actingAs($this->admin())
            ->test(AdvancedFarmerFilter::class)
            ->instance()
            ->optionsCampagnes();

        $this->assertArrayHasKey('', $options);
        $this->assertArrayHasKey(FarmerTable::TOUTES_CAMPAGNES, $options);
        $this->assertSame('Toutes les campagnes', $options[FarmerTable::TOUTES_CAMPAGNES]);
    }
}
