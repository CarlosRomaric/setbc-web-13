<?php

namespace Tests\Feature\Agribusiness;

use App\Http\Livewire\Agribusiness\AgribusinessTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Agribusiness\AgribusinessListService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  CHOISIR UNE CAMPAGNE, C'EST DEMANDER CEUX QUI Y ONT ACHETÉ
 * ============================================================================
 *
 * Sur la recherche multicritère des coopératives, ajouter le critère
 * « Campagne » et valider ne montre plus que les coopératives ayant acheté sur
 * cette campagne.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CELA CHANGE
 * ----------------------------------------------------------------------------
 *
 * Avant, le critère ne touchait que les CHIFFRES des colonnes : la liste
 * gardait exactement les mêmes lignes, la plupart à zéro, et il fallait ajouter
 * un second critère « Activité » pour obtenir ce que le premier laissait
 * attendre. Demander une campagne et recevoir des coopératives qui n'y ont rien
 * fait n'est pas une réponse utile.
 *
 * ⚠️ LE PRODUIT EST DÉJÀ DEDANS. Une campagne appartient à une spéculation, et
 * l'agrégat d'achats est borné à la campagne : « a acheté sur cette campagne »
 * veut donc bien dire « a acheté ce produit-là ».
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA PORTE DE SORTIE — ET POURQUOI ELLE EXISTE
 * ----------------------------------------------------------------------------
 *
 * Dès que le critère « Activité » est AJOUTÉ, c'est lui qui décide, même laissé
 * sur « Toutes ». Sans cela :
 *
 *   - « Inactives » deviendrait inatteignable dès qu'une campagne est choisie,
 *     deux critères se contrediraient, et le plus discret gagnerait en silence ;
 *   - « Quelles coopératives étaient agréées sur la campagne passée ? »
 *     deviendrait impossible à poser, alors que la question est légitime et
 *     n'a rien à voir avec le fait d'avoir acheté.
 *
 * ⚠️ ET L'ÉCRAN D'ACCUEIL NE FILTRE RIEN. La campagne appliquée par défaut vient
 * de la SESSION, pas du panneau : elle ne pose pas de clé « year_id » et
 * n'entraîne donc aucune restriction. Ouvrir la page continue de montrer toutes
 * les coopératives du périmètre.
 */
class AgribusinessCampagneImpliqueAchatTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Year $campagne;
    private Year $campagnePrecedente;
    private Delegation $nord;
    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ Les observateurs d'achat planifient un recalcul de hash à l'extinction
        // de PHP, quand le conteneur n'existe plus : sans ce garde, la suite affiche
        // « passed » puis meurt en fatal, code de sortie 255. Du rouge invisible —
        // voir NeutralizesShutdownObservers.
        $this->neutralizeShutdownObservers();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->campagnePrecedente = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);

        // CONSEIL : profil national, il voit toutes les délégations.
        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session()->put('year_id', $this->campagne->id);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function cooperative(string $reference): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => $reference,
            'delegation_id' => $this->nord->id,
        ]);
    }

    private function achat(Agribusiness $coop, int $poids, string $date, Year $campagne): void
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);

        $achat = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($delegue)
            ->forYear($campagne)
            ->create(['created_at' => $date, 'updated_at' => $date]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => $poids,
            'amount' => $poids * 10,
        ]);
    }

    /** Les références rendues par l'écran pour ces critères. */
    private function references(array $criteres = []): array
    {
        $composant = Livewire::actingAs($this->conseil)->test(AgribusinessTable::class);

        if ($criteres !== []) {
            $composant->set('advancedFilters', $criteres);
        }

        return $composant->instance()->query()->get()->pluck('reference')->all();
    }

    // ------------------------------------------------------------------------
    // LE COMPORTEMENT DEMANDÉ
    // ------------------------------------------------------------------------

    /** @test */
    public function choisir_une_campagne_ne_laisse_que_celles_qui_y_ont_achete(): void
    {
        $acheteuse = $this->cooperative('SCACHETE');
        $this->cooperative('SCRIEN');

        $this->achat($acheteuse, 500, '2025-11-05 08:00:00', $this->campagne);

        $references = $this->references(['year_id' => (string) $this->campagne->id]);

        $this->assertContains('SCACHETE', $references);
        $this->assertNotContains(
            'SCRIEN',
            $references,
            "Demander une campagne et recevoir une cooperative qui n'y a rien achete n'est pas une reponse utile."
        );
    }

    /**
     * L'achat doit être SUR la campagne demandée, pas sur une autre.
     *
     * @test
     */
    public function un_achat_sur_une_autre_campagne_ne_suffit_pas(): void
    {
        $coop = $this->cooperative('SCAUTRE');
        $this->achat($coop, 500, '2024-11-05 08:00:00', $this->campagnePrecedente);

        $this->assertNotContains('SCAUTRE', $this->references(['year_id' => (string) $this->campagne->id]));
        $this->assertContains('SCAUTRE', $this->references(['year_id' => (string) $this->campagnePrecedente->id]));
    }

    // ------------------------------------------------------------------------
    // CE QUI NE DOIT PAS CHANGER
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE CŒUR DE LA RÈGLE : sans critère « Campagne », rien n'est restreint.
     *
     * La campagne appliquée par défaut vient de la session. Si elle déclenchait
     * la restriction, ouvrir la page masquerait d'un coup toutes les
     * coopératives sans achat — un changement que personne n'a demandé, sur
     * l'écran d'accueil.
     *
     * @test
     */
    public function sans_critere_de_campagne_la_liste_reste_complete(): void
    {
        $acheteuse = $this->cooperative('SCACHETE');
        $this->cooperative('SCRIEN');

        $this->achat($acheteuse, 500, '2025-11-05 08:00:00', $this->campagne);

        $references = $this->references();

        $this->assertContains('SCACHETE', $references);
        $this->assertContains('SCRIEN', $references);
    }

    /**
     * ⚠️ LA PORTE DE SORTIE. Le critère « Activité » ajouté et laissé sur
     * « Toutes » rend la liste complète, campagne ou pas.
     *
     * @test
     */
    public function le_critere_activite_laisse_sur_toutes_reouvre_la_liste(): void
    {
        $acheteuse = $this->cooperative('SCACHETE');
        $this->cooperative('SCRIEN');

        $this->achat($acheteuse, 500, '2025-11-05 08:00:00', $this->campagne);

        $references = $this->references([
            'year_id' => (string) $this->campagne->id,
            'activity_status' => '',
        ]);

        $this->assertContains('SCACHETE', $references);
        $this->assertContains(
            'SCRIEN',
            $references,
            "Le critere Activite ajoute doit decider, meme laisse sur Toutes."
        );
    }

    /**
     * ⚠️ Sans cette règle, « Inactives » serait devenu inatteignable dès qu'une
     * campagne est choisie : le critère implicite aurait contredit le critère
     * explicite, et gagné en silence.
     *
     * @test
     */
    public function inactives_reste_atteignable_avec_une_campagne(): void
    {
        $acheteuse = $this->cooperative('SCACHETE');
        $this->cooperative('SCRIEN');

        $this->achat($acheteuse, 500, '2025-11-05 08:00:00', $this->campagne);

        $references = $this->references([
            'year_id' => (string) $this->campagne->id,
            'activity_status' => AgribusinessListService::INACTIVE,
        ]);

        $this->assertContains('SCRIEN', $references);
        $this->assertNotContains('SCACHETE', $references);
    }

    /** @test */
    public function actives_explicitement_demandees_se_comporte_comme_avant(): void
    {
        $acheteuse = $this->cooperative('SCACHETE');
        $this->cooperative('SCRIEN');

        $this->achat($acheteuse, 500, '2025-11-05 08:00:00', $this->campagne);

        $references = $this->references([
            'year_id' => (string) $this->campagne->id,
            'activity_status' => AgribusinessListService::ACTIVE,
        ]);

        $this->assertContains('SCACHETE', $references);
        $this->assertNotContains('SCRIEN', $references);
    }
}
