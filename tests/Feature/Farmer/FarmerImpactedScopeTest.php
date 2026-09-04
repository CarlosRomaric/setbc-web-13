<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\FarmerImpacted\FarmerImpactedTable;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉCRAN « PRODUCTEURS ACTIFS » (/producteurs-impactes)
 * ============================================================================
 *
 * Sa définition tient en une phrase : les producteurs ayant fait AU MOINS UN
 * ACHAT sur la campagne consultée. C'est cette phrase qui était fausse.
 *
 * ⚠️ L'ÉCRAN NE REGARDAIT PAS LA CAMPAGNE, MAIS UNE FENÊTRE DE DATES —
 * du début de campagne à AUJOURD'HUI :
 *
 *     Purchase::whereBetween('created_at', [$year->year_start_at, date('Y-m-d')])
 *
 * D'où deux erreurs de sens opposé, aucune visible à l'écran :
 *
 *   1. DES PRODUCTEURS EN TROP — la borne haute étant le jour même et non la
 *      fin de campagne, tout achat d'une AUTRE campagne tombant dans
 *      l'intervalle faisait entrer son producteur. Mesuré en local : 41
 *      producteurs affichés pour 25 réels.
 *
 *   2. DES PRODUCTEURS MANQUANTS — « date('Y-m-d') » vaut MINUIT une fois
 *      comparé à un datetime, donc les achats DU JOUR étaient exclus.
 *
 * Ces tests fixent la définition dans les deux sens : qui doit y être, et qui
 * ne doit pas y être.
 */
class FarmerImpactedScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagneEnCours;

    private Year $campagnePassee;

    private Agribusiness $cooperative;

    protected function setUp(): void
    {
        parent::setUp();

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);

        // ⚠️ Les dates sont posées comme en production (« 2026-03-01 »), et non
        // au format du factory (« 2025 »), sans quoi la fenêtre de dates de
        // l'ancien code ne se comporterait pas comme sur le serveur.
        $this->campagneEnCours = Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 1,
            'year_start_at' => now()->subDays(30)->toDateString(),
            'year_end_at' => now()->addDays(60)->toDateString(),
        ]);

        $this->campagnePassee = Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 2,
            'year_start_at' => now()->subDays(400)->toDateString(),
            'year_end_at' => now()->subDays(40)->toDateString(),
        ]);

        $this->cooperative = Agribusiness::factory()->create();

        $administrateur = User::factory()->create(['type' => 'ADMIN']);
        $this->actingAs($administrateur);
        // La session porte une CHAINE en production (elle vient d'une requete HTTP).
        session()->put('year_id', (string) $this->campagneEnCours->id);
        session()->put('speculation_id', (string) $speculation->id);
    }

    private function producteur(string $matricule, ?Agribusiness $cooperative = null): Farmer
    {
        return Farmer::factory()->create([
            'identifier' => $matricule,
            'agribusiness_id' => ($cooperative ?? $this->cooperative)->id,
        ]);
    }

    private function achat(Farmer $producteur, Year $campagne, $quand): Purchase
    {
        return Purchase::factory()->create([
            'farmer_id' => $producteur->id,
            'year_id' => $campagne->id,
            'created_at' => $quand,
        ]);
    }

    /** Les matricules que l'écran affiche, filtres éventuels appliqués. */
    private function matriculesAffiches(array $filtres = []): array
    {
        $composant = Livewire::test(FarmerImpactedTable::class);

        foreach ($filtres as $nom => $valeur) {
            $composant->set('filters.' . $nom, $valeur);
        }

        return $composant->instance()->query()->get()->pluck('identifier')->sort()->values()->all();
    }

    /** Le cas nominal : un achat sur la campagne fait apparaître le producteur. */
    public function test_un_producteur_ayant_achete_sur_la_campagne_apparait(): void
    {
        $actif = $this->producteur('ACTIF-001');
        $this->achat($actif, $this->campagneEnCours, now()->subDays(5));

        $this->assertContains('ACTIF-001', $this->matriculesAffiches());
    }

    /**
     * ========================================================================
     *  ⚠️ LE DÉFAUT PRINCIPAL : UN ACHAT D'UNE AUTRE CAMPAGNE
     * ========================================================================
     *
     * Ce producteur n'a acheté que sur la campagne PASSÉE. Mais son achat tombe
     * dans la fenêtre [début de la campagne en cours ; aujourd'hui], donc
     * l'ancienne requête le faisait entrer.
     *
     * C'est exactement ce qui gonflait la liste — et l'écart grandit à chaque
     * campagne, puisque la borne haute reste « aujourd'hui ».
     */
    public function test_un_achat_d_une_autre_campagne_ne_fait_pas_entrer_son_producteur(): void
    {
        $ancien = $this->producteur('ANCIEN-002');
        // Dans la fenêtre de dates de la campagne en cours, mais rattaché à la
        // campagne passée : le year_id est la seule vérité.
        $this->achat($ancien, $this->campagnePassee, now()->subDays(10));

        $this->assertNotContains(
            'ANCIEN-002',
            $this->matriculesAffiches(),
            "Un producteur sans aucun achat sur la campagne est liste comme actif."
        );
    }

    /**
     * ⚠️ L'AUTRE SENS : LES ACHATS DU JOUR ÉTAIENT INVISIBLES.
     *
     * La borne haute valait « aujourd'hui à minuit ». Un producteur dont le seul
     * achat est celui du jour n'apparaissait donc pas — et comme le created_at
     * venu du mobile est précis à la minute, aucun achat ne tombe jamais pile à
     * 00:00:00. C'est tous les jours, pour tout le monde, jusqu'au lendemain.
     */
    public function test_un_achat_du_jour_fait_apparaitre_son_producteur(): void
    {
        $duJour = $this->producteur('DUJOUR-003');
        $this->achat($duJour, $this->campagneEnCours, now());

        $this->assertContains(
            'DUJOUR-003',
            $this->matriculesAffiches(),
            "L'achat du jour est exclu : la borne haute s arrete a minuit."
        );
    }

    /** Un producteur sans le moindre achat n'a rien à faire sur cet écran. */
    public function test_un_producteur_sans_achat_n_apparait_pas(): void
    {
        $this->producteur('SANSACHAT-004');

        $this->assertNotContains('SANSACHAT-004', $this->matriculesAffiches());
    }

    /**
     * ========================================================================
     *  ⚠️ LA PÉRIODE S'APPLIQUE SANS QU'ON AIT À TAPER UNE RECHERCHE
     * ========================================================================
     *
     * Les deux filtres de date étaient imbriqués DANS la closure de la
     * recherche. Sans terme saisi, poser une période ne faisait rien : l'écran
     * répondait la liste entière, sans erreur, sans message. L'utilisateur
     * croyait lire une semaine et lisait la campagne.
     */
    public function test_la_periode_s_applique_sans_recherche(): void
    {
        $actif = $this->producteur('PERIODE-005');
        $this->achat($actif, $this->campagneEnCours, now()->subDays(5));

        // Une période qui commence demain ne peut contenir aucun achat.
        $resultat = $this->matriculesAffiches([
            'start_date' => now()->addDay()->toDateString(),
        ]);

        $this->assertNotContains(
            'PERIODE-005',
            $resultat,
            'La periode est ignoree tant qu aucune recherche n est saisie.'
        );
    }

    /**
     * ⚠️ ET ELLE BORNE LA DATE D'ACHAT, PAS LA DATE D'INSCRIPTION.
     *
     * Les filtres portaient sur « farmers.created_at ». Demander « les
     * producteurs actifs de la semaine dernière » rendait ceux INSCRITS cette
     * semaine-là — deux questions différentes, une seule réponse.
     */
    public function test_la_periode_borne_la_date_d_achat(): void
    {
        $producteur = $this->producteur('ACHATDATE-006');
        // Fiche créée il y a longtemps, achat récent.
        $producteur->forceFill(['created_at' => now()->subDays(300)])->save();
        $this->achat($producteur, $this->campagneEnCours, now()->subDays(2));

        $resultat = $this->matriculesAffiches([
            'start_date' => now()->subDays(3)->toDateString(),
            'end_date' => now()->toDateString(),
        ]);

        $this->assertContains(
            'ACHATDATE-006',
            $resultat,
            "La periode regarde la date d inscription : un achat recent est manque."
        );
    }

    /** La colonne « Dernier achat » porte le dernier achat DE LA CAMPAGNE. */
    public function test_la_date_du_dernier_achat_est_remontee(): void
    {
        $producteur = $this->producteur('DERNIER-007');
        $this->achat($producteur, $this->campagneEnCours, now()->subDays(20));
        $this->achat($producteur, $this->campagneEnCours, now()->subDays(3));

        $ligne = Livewire::test(FarmerImpactedTable::class)
            ->instance()
            ->query()
            ->get()
            ->firstWhere('identifier', 'DERNIER-007');

        $this->assertNotNull($ligne);
        $this->assertSame(
            now()->subDays(3)->toDateString(),
            date('Y-m-d', strtotime($ligne->dernier_achat_at))
        );
    }

    /**
     * 🔐 LE CLOISONNEMENT N'A PAS BOUGÉ.
     *
     * La requête a été réécrite entièrement : le risque n'est pas que la
     * campagne soit mal lue — c'est testé plus haut — mais qu'une coopérative
     * se mette à voir les producteurs d'une autre.
     */
    public function test_une_cooperative_ne_voit_que_ses_producteurs(): void
    {
        $voisine = Agribusiness::factory()->create();

        $chezMoi = $this->producteur('CHEZMOI-008');
        $chezElle = $this->producteur('CHEZELLE-009', $voisine);

        $this->achat($chezMoi, $this->campagneEnCours, now()->subDays(4));
        $this->achat($chezElle, $this->campagneEnCours, now()->subDays(4));

        $this->actingAs(User::factory()->coop($this->cooperative)->create());

        $matricules = $this->matriculesAffiches();

        $this->assertContains('CHEZMOI-008', $matricules);
        $this->assertNotContains('CHEZELLE-009', $matricules);
    }
}
