<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\PurchaseEvolutionChart;
use App\Models\Speculation;
use App\Models\Year;
use App\Support\SpeculationScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE GRAPHE SUIT LE SÉLECTEUR « SÉLECTIONNER LE PRODUIT »
 * ============================================================================
 *
 * Le tableau de bord porte un sélecteur de spéculation (cacao, café, TOUT).
 * Le graphe « Évolution des types d'Achats » l'ignorait : il additionnait
 * toutes les campagnes actives quel que soit le produit choisi. La page
 * annonçait donc « Cacao » en tête et montrait un graphe cacao + café en
 * dessous.
 *
 * ⚠️ POURQUOI CE DÉFAUT EST DANGEREUX PLUTÔT QUE GÊNANT. Un graphe qui refuse
 * de s'afficher, on le signale. Un graphe qui affiche des tonnages plausibles
 * mais pour le mauvais périmètre, personne ne le remarque — on le lit, on en
 * tire une conclusion, et on décide dessus. C'est du café ajouté au cacao sans
 * que rien à l'écran ne le dise.
 *
 * Ces tests fixent les trois cas du sélecteur, plus celui — le plus piégeux —
 * où personne n'y a encore touché.
 */
class PurchaseEvolutionChartScopeTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    private Speculation $cacao;
    private Speculation $cafe;
    private Year $campagneCacao;
    private Year $campagneCafe;

    protected function setUp(): void
    {
        parent::setUp();

        // On repart d'un jeu maîtrisé : les campagnes déjà actives en base
        // fausseraient le décompte des campagnes retenues.
        Year::where('state', 1)->update(['state' => 0]);

        // On passe par les fabriques : la table « years » compte une quinzaine
        // de colonnes obligatoires SANS valeur par défaut (price, tare, yield,
        // min_weight…). Les énumérer à la main ici, c'est un test qui casse dès
        // qu'une colonne s'ajoute, pour une raison sans rapport avec son sujet.
        $this->cacao = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->cafe = Speculation::factory()->create(['speculation_name' => 'Café']);

        $this->campagneCacao = $this->campagneActive($this->cacao, 'Campagne cacao de test');
        $this->campagneCafe = $this->campagneActive($this->cafe, 'Campagne café de test');
    }

    /**
     * Une campagne en cours pour cette spéculation.
     *
     * ⚠️ LES DATES SONT POSÉES À LA MAIN, ET C'EST NÉCESSAIRE. YearFactory met
     * « 2025 » dans year_start_at — une ANNÉE — alors que la base de production
     * y stocke une DATE complète (« 2026-03-01 »). Le graphe fait
     * Carbon::parse() dessus pour borner sa période : avec la valeur de la
     * fabrique, il calculerait des mois qui n'ont rien à voir avec la réalité,
     * et le test passerait sur une forme de donnée qui n'existe nulle part.
     * (La fabrique elle-même mériterait d'être alignée — hors périmètre ici.)
     */
    private function campagneActive(Speculation $speculation, string $nom): Year
    {
        return Year::factory()
            ->current()
            ->forSpeculation($speculation)
            ->create([
                'name' => $nom,
                'year_start_at' => now()->subMonths(3)->format('Y-m-d'),
                'year_end_at' => now()->addMonths(3)->format('Y-m-d'),
            ]);
    }

    /** Le bloc « period » du graphe, pour ce choix de spéculation. */
    private function periodePour($speculationId): array
    {
        session()->put(SpeculationScope::SESSION_KEY, $speculationId);

        $composant = Livewire::actingAs($this->userWithRole('ADMINISTRATEUR'))
            ->test(PurchaseEvolutionChart::class);

        return $composant->get('chartData')['period'];
    }

    // ------------------------------------------------------------------------
    // LES TROIS CHOIX DU SÉLECTEUR
    // ------------------------------------------------------------------------

    public function test_cacao_selectionne_ne_retient_que_la_campagne_cacao(): void
    {
        $periode = $this->periodePour($this->cacao->id);

        $this->assertSame('Cacao', $periode['speculation_name']);
        $this->assertStringContainsString('Campagne cacao de test', $periode['campaign_name']);
        $this->assertStringNotContainsString('café', mb_strtolower($periode['campaign_name']));
    }

    public function test_cafe_selectionne_ne_retient_que_la_campagne_cafe(): void
    {
        $periode = $this->periodePour($this->cafe->id);

        $this->assertSame('Café', $periode['speculation_name']);
        $this->assertStringContainsString('Campagne café de test', $periode['campaign_name']);
        $this->assertStringNotContainsString('cacao', mb_strtolower($periode['campaign_name']));
    }

    /**
     * « TOUT » doit retenir les DEUX campagnes. C'est le seul cas où le graphe
     * a le droit d'additionner des spéculations différentes — et l'en-tête le
     * dit, au lieu de nommer arbitrairement l'une des deux.
     */
    public function test_tout_selectionne_retient_les_deux_campagnes(): void
    {
        $periode = $this->periodePour(SpeculationScope::ALL);

        $this->assertSame('Toutes les spéculations', $periode['speculation_name']);
        $this->assertStringContainsString('Campagne cacao de test', $periode['campaign_name']);
        $this->assertStringContainsString('Campagne café de test', $periode['campaign_name']);
    }

    /**
     * ⚠️ LE CAS LE PLUS PIÉGEUX : personne n'a encore touché au sélecteur.
     *
     * On pourrait croire qu'« aucun choix » signifie « tout ». C'est faux : le
     * sélecteur du menu affiche la PREMIÈRE spéculation comme sélectionnée tant
     * que la session est vide. Répondre « tout » ferait donc afficher un graphe
     * à deux produits sous un sélecteur qui en annonce un seul — la
     * contradiction exacte qu'on vient de corriger, réintroduite par la porte
     * de derrière.
     */
    public function test_aucun_choix_vaut_la_premiere_speculation_pas_toutes(): void
    {
        session()->forget(SpeculationScope::SESSION_KEY);

        $composant = Livewire::actingAs($this->userWithRole('ADMINISTRATEUR'))
            ->test(PurchaseEvolutionChart::class);

        $periode = $composant->get('chartData')['period'];

        $premiere = Speculation::first();

        $this->assertSame($premiere->speculation_name, $periode['speculation_name']);
        $this->assertNotSame('Toutes les spéculations', $periode['speculation_name']);
    }

    // ------------------------------------------------------------------------
    // LES BORNES DE LA PÉRIODE SUIVENT, ELLES AUSSI
    // ------------------------------------------------------------------------

    /**
     * La période affichée, les mois en abscisse et la requête des achats
     * découlent TOUS des campagnes retenues. Vérifier les bornes, c'est
     * vérifier que la restriction s'est bien propagée au-delà du seul libellé.
     */
    public function test_les_bornes_de_periode_suivent_les_campagnes_retenues(): void
    {
        $this->campagneCafe->update([
            'year_start_at' => now()->subMonths(10)->format('Y-m-d'),
        ]);

        $cacao = $this->periodePour($this->cacao->id);
        $tout = $this->periodePour(SpeculationScope::ALL);

        // Le café commence bien plus tôt : « tout » doit donc démarrer avant
        // le cacao seul. Si les deux dates étaient identiques, c'est que le
        // filtre n'aurait pas atteint le calcul des bornes.
        $this->assertTrue(
            $tout['start'] < $cacao['start'],
            "La période de « tout » devrait démarrer avant celle du cacao seul."
        );
    }

    // ------------------------------------------------------------------------
    // AUCUNE CAMPAGNE POUR CE PRODUIT
    // ------------------------------------------------------------------------

    /**
     * Un produit dont la campagne est close n'est pas une panne. Le message
     * nomme donc le produit concerné : « aucune campagne active » tout court
     * ferait ouvrir un ticket.
     */
    public function test_un_produit_sans_campagne_active_le_dit_en_nommant_le_produit(): void
    {
        $this->campagneCacao->update(['state' => 0]);

        session()->put(SpeculationScope::SESSION_KEY, $this->cacao->id);

        $composant = Livewire::actingAs($this->userWithRole('ADMINISTRATEUR'))
            ->test(PurchaseEvolutionChart::class);

        $this->assertStringContainsString('Cacao', $composant->get('chartData')['error']);
    }
}
