<?php

namespace Tests\Feature\Dashboard;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  « ESPÈCES » PARLE DE LA MÊME PÉRIODE QUE « MONTANT TOTAL ACHETÉ »
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  🐞 UNE LIGNE QUI DÉPASSAIT LE TOTAL DONT ELLE EST UNE PART
 * ----------------------------------------------------------------------------
 *
 * Pour un profil sans coopérative, « Espèces » sommait TOUTES les campagnes
 * actives de la spéculation (`years.state = 1`), pendant que « Montant total
 * acheté » et « Push » se bornaient à la campagne SÉLECTIONNÉE.
 *
 * Deux campagnes cacao peuvent être actives en même temps — la principale et
 * l'intermédiaire — et l'écart devenait alors spectaculaire. Observé en QA :
 * 4 556 500 FCFA d'espèces sous un total acheté de 2 325 600 FCFA.
 *
 * ⚠️ RIEN NE LE SIGNALAIT. Les deux nombres s'affichent côte à côte, chacun
 * plausible pris seul ; il faut les additionner pour voir que l'un déborde
 * l'autre. C'est exactement le genre d'écart qu'un écran ne rattrape jamais.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUE CES TESTS NE PRÉTENDENT PAS
 * ----------------------------------------------------------------------------
 *
 * Que la carte « Montants (FCFA) » s'additionne au total acheté. Elle ne le peut
 * pas, et c'est assumé : le total contient aussi les achats IMPAYÉS SANS
 * dépôt-vente — des ventes directes en attente de paiement — que la carte
 * n'affiche pas, par choix. Voir DepotVenteNonRegleTest.
 *
 * Ce qui est figé ici est plus modeste et plus sûr : les deux cartes comptent
 * les mêmes achats, sur les mêmes campagnes, avec le même cloisonnement.
 */
class EspecesSuitLesCampagnesTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Year $principale;
    private Year $intermediaire;
    private Delegation $nord;
    private Agribusiness $coop;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();

        $this->cacao = Speculation::factory()->cacao()->create();

        // ⚠️ DEUX campagnes cacao ACTIVES en même temps : c'est le décor qui
        // faisait déborder « Espèces ». La principale et l'intermédiaire
        // coexistent réellement en production.
        $this->principale = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->intermediaire = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->coop = Agribusiness::factory()->create(['delegation_id' => $this->nord->id]);

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $this->coop->id,
        ]);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Un achat payé en espèces, sur la campagne donnée. */
    private function achat(Year $campagne, float $montant, ?User $acheteur = null): Purchase
    {
        $achat = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($acheteur ?: $this->delegue)
            ->forYear($campagne)
            ->create(['cash_amount' => $montant, 'amount_push' => 0]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => $montant,
        ]);

        return $achat;
    }

    private function especes(User $user, $campagneSelectionnee): float
    {
        return (float) (new StatsService())->cashPaidAmount(
            $user->fresh(),
            null,
            (string) $this->cacao->id,
            $campagneSelectionnee
        );
    }

    private function totalAchete(User $user, $campagneSelectionnee): float
    {
        return (float) (new StatsService())->purchasedAmount(
            $user->fresh(),
            null,
            (string) $this->cacao->id,
            $campagneSelectionnee
        );
    }

    // ------------------------------------------------------------------------
    // LE CŒUR DU DÉFAUT
    // ------------------------------------------------------------------------

    /**
     * 🔴 « Espèces » se borne à la campagne sélectionnée, comme le total.
     *
     * @test
     */
    public function les_especes_se_bornent_a_la_campagne_selectionnee(): void
    {
        $this->achat($this->principale, 300000);
        $this->achat($this->intermediaire, 900000);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(
            300000.0,
            $this->especes($conseil, $this->principale->id),
            "L'intermediaire ne doit pas entrer dans les especes de la principale."
        );
    }

    /**
     * 🔴 LA PROPRIÉTÉ QUI COMPTE : une part ne dépasse pas son tout.
     *
     * @test
     */
    public function les_especes_ne_depassent_jamais_le_total_achete(): void
    {
        $this->achat($this->principale, 300000);
        $this->achat($this->intermediaire, 900000);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        foreach ([$this->principale->id, $this->intermediaire->id] as $campagne) {
            $this->assertLessThanOrEqual(
                $this->totalAchete($conseil, $campagne),
                $this->especes($conseil, $campagne),
                'Une ligne de la carte ne peut pas depasser le total dont elle est une part.'
            );
        }
    }

    /**
     * ⚠️ SANS CAMPAGNE SÉLECTIONNÉE, les deux cartes retombent sur le MÊME
     * ensemble — les campagnes du tableau de bord pour la spéculation choisie.
     *
     * @test
     */
    public function sans_campagne_selectionnee_les_deux_cartes_couvrent_le_meme_ensemble(): void
    {
        $this->achat($this->principale, 300000);
        $this->achat($this->intermediaire, 900000);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(1200000.0, $this->especes($conseil, null));
        $this->assertSame(1200000.0, $this->totalAchete($conseil, null));
    }

    // ------------------------------------------------------------------------
    // CE QUE LA RÉÉCRITURE CHANGE, ET QU'IL FAUT ASSUMER
    // ------------------------------------------------------------------------

    /**
     * ⚠️ POUR UN PROFIL NATIONAL, LE TYPE D'ACHETEUR N'ENTRE PAS EN COMPTE —
     * comme dans « Montant total acheté ».
     *
     * ⚠️ MAIS LE FILTRE « users.type = delegue » SUBSISTE POUR LES SEULS
     * ADMINISTRATEURS DE COOPÉRATIVE, et ce test ne le remet pas en cause. Chez
     * eux, « Espèces » n'est donc pas une part du total affiché au-dessus : c'est
     * le dernier écart connu de cette carte, et le retirer ferait AUGMENTER le
     * montant lu par chaque coopérative du jour au lendemain — une décision
     * métier, pas un effet de bord d'une correction de période.
     * CashPaidStatsTest documente ce filtre comme voulu.
     *
     * @test
     */
    public function un_achat_saisi_par_un_non_delegue_compte_comme_dans_le_total(): void
    {
        $autreCompte = User::factory()->create([
            'type' => 'CONSEIL',
            'agribusiness_id' => $this->coop->id,
        ]);

        $this->achat($this->principale, 100000);
        $this->achat($this->principale, 50000, $autreCompte);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(150000.0, $this->especes($conseil, $this->principale->id));
        $this->assertSame(
            $this->totalAchete($conseil, $this->principale->id),
            $this->especes($conseil, $this->principale->id),
            'Les deux cartes doivent compter les memes achats.'
        );
    }

    // ------------------------------------------------------------------------
    // LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /** @test */
    public function un_profil_cooperative_reste_borne_a_la_sienne(): void
    {
        $voisine = Agribusiness::factory()->create(['delegation_id' => $this->nord->id]);
        $delegueVoisin = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $voisine->id,
        ]);

        $this->achat($this->principale, 100000);
        $this->achat($this->principale, 700000, $delegueVoisin);

        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $this->coop->id,
            'delegation_id' => $this->nord->id,
        ]);

        $this->assertSame(100000.0, $this->especes($gerant, $this->principale->id));
    }

    /**
     * ⚠️ **LE CONSEIL EST UN PROFIL NATIONAL.** L'ancienne branche qui le
     * concernait comparait « users.agribusiness_id » à un identifiant NUL — le
     * tableau de bord effaçant la coopérative de session pour les profils
     * nationaux — et « = NULL » ne correspond à aucune ligne en SQL. Le Conseil
     * lisait donc 0 FCFA sur une carte censée porter le pays entier.
     *
     * @test
     */
    public function le_conseil_voit_le_pays_et_non_zero(): void
    {
        $this->achat($this->principale, 250000);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(250000.0, $this->especes($conseil, $this->principale->id));
    }
}
