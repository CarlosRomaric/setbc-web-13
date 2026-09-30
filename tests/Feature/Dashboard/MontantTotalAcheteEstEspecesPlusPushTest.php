<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  « MONTANT TOTAL ACHETÉ » = ESPÈCES + PUSH, ET RIEN D'AUTRE
 * ============================================================================
 *
 * Règle métier posée le 30/09/2026. C'est un CHANGEMENT DE DÉFINITION, pas une
 * correction de bug :
 *
 *   « Montant total acheté » = la somme des achats réglés en ESPÈCES et par
 *   PUSH, sur la campagne en cours de la spéculation choisie — « Tout »
 *   additionnant les deux spéculations. LES ACHATS NON RÉGLÉS N'Y ENTRENT PAS.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE LA CARTE MONTRAIT AVANT, ET POURQUOI ÇA POSAIT PROBLÈME
 * ----------------------------------------------------------------------------
 *
 * Elle sommait `purchase_items.amount` SANS AUCUN FILTRE DE STATUT. Elle
 * contenait donc trois choses : ce qui avait été payé, ce qui restait dû sous
 * dépôt-vente, et ce qui restait dû sans dépôt-vente. Cette troisième catégorie
 * n'apparaissait NULLE PART à l'écran — on lisait un total dont une part, la
 * plus grosse en base de développement, n'était portée par aucune ligne.
 *
 * ⚠️ D'où l'égalité impossible que tout le monde refaisait de tête :
 * « Espèces + Push + Dépôt-vente ≠ Montant total acheté ». En ramenant le total
 * au seul règlement, l'écart disparaît : ce qui reste dû se lit sur la ligne
 * « Dépôt-vente (Non réglé) », et nulle part ailleurs.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE TEST PASSE PAR LE CONTRÔLEUR, ET NON PAR LE SERVICE
 * ----------------------------------------------------------------------------
 *
 * Parce que la campagne affichée n'est pas choisie par le service mais par le
 * contrôleur, à partir de la session. Un test écrit au niveau du service
 * resterait vert pendant que l'écran montrerait autre chose.
 *
 * ⚠️ ON N'APPELLE PAS LA ROUTE HTTP : elle traverse l'authentification et les
 * permissions, qui vivent en base et diffèrent d'un environnement à l'autre. On
 * instancie le contrôleur — ce que fait Laravel — après avoir posé la session.
 */
class MontantTotalAcheteEstEspecesPlusPushTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Speculation $cafe;
    private Year $campagneCacao;
    private Year $campagneCafe;
    private Year $campagneCacaoClose;
    private User $delegue;
    private User $profilNational;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->cafe = Speculation::factory()->cafe()->create();

        // Le décor réel : UNE campagne en cours par produit, jamais deux du même.
        $this->campagneCacao = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->campagneCafe = Year::factory()->current()->forSpeculation($this->cafe)->create();

        // Une campagne cacao CLÔTURÉE. Elle sert deux fois : à vérifier que le
        // total s'y arrête, et que le dépôt-vente, lui, continue de la compter.
        $this->campagneCacaoClose = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->create(['delegation_id' => $delegation->id]);

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        /**
         * ⚠️ UN PROFIL NATIONAL, ET C'EST « CONSEIL » QU'ON UTILISE ICI.
         *
         * La demande décrit un écran consulté par un DÉVELOPPEUR. Le profil
         * développeur voit lui aussi le pays entier — les deux tombent dans le
         * même cas de limiterAuPerimetre(). Mais il se reconnaît par un RÔLE
         * (hasRole('DEVELOPER')), donc par des lignes de permissions qui vivent
         * en base et diffèrent d'un environnement à l'autre : un test qui s'y
         * appuierait serait vert ou rouge selon la machine. « CONSEIL » se
         * reconnaît par la colonne `type`, et couvre exactement le même chemin.
         */
        $this->profilNational = User::factory()->create(['type' => 'CONSEIL']);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /**
     * Un achat, avec son règlement écrit à la main.
     *
     * ⚠️ LES COLONNES SONT RENSEIGNÉES SÉPARÉMENT, EXPRÈS. Les lignes de la
     * carte lisent des colonnes DIFFÉRENTES du même achat : « Espèces » lit
     * `purchases.cash_amount`, « Push » lit `purchases.amount_push`, et le
     * dépôt-vente part de `purchase_items.amount`. En donnant au montant des
     * sacs une valeur qui ne correspond pas au règlement, on rend visible toute
     * carte qui lirait la mauvaise colonne.
     */
    private function achat(Year $campagne, string $statut, float $especes, float $push, float $montantSacs): Purchase
    {
        $achat = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($this->delegue)
            ->forYear($campagne)
            ->create([
                'status' => $statut,
                'cash_amount' => $especes,
                'amount_push' => $push,
            ]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => $montantSacs,
        ]);

        return $achat;
    }

    /**
     * Le contrôleur tel que Laravel le construit, session déjà posée.
     *
     * ⚠️ L'ORDRE COMPTE : le constructeur de StatsController résout la campagne
     * de session. Le construire AVANT d'écrire la session lui ferait lire la
     * précédente, et le test mesurerait autre chose que ce qu'il croit.
     *
     * @param mixed $speculationId L'id du produit choisi, ou 'tout'.
     * @param mixed $yearId        Ce que le sélecteur range en session : la
     *                             campagne du produit, ou 0 sur « Tout ».
     */
    private function cartes($speculationId, $yearId): StatsController
    {
        $this->actingAs($this->profilNational);

        session()->put('speculation_id', $speculationId);
        session()->put('year_id', $yearId);

        // Le tableau de bord efface la coopérative de session pour les profils
        // nationaux : sans ça, le cloisonnement se refermerait sur une coop.
        session()->forget('agribusiness_id');

        return app(StatsController::class);
    }

    /** Le contenu de la clé « result » d'une réponse JSON, en nombre. */
    private function montant($reponse): float
    {
        $donnees = json_decode($reponse->getContent(), true);

        // Certaines cartes passent par format_amount(), qui sépare les milliers
        // par une espace. On la retire pour pouvoir comparer des nombres.
        return (float) str_replace(' ', '', (string) $donnees['result']);
    }

    // ------------------------------------------------------------------------
    // LA RÈGLE
    // ------------------------------------------------------------------------

    /** @test */
    public function le_total_vaut_exactement_les_especes_plus_le_push(): void
    {
        $this->achat($this->campagneCacao, 'PAYE', 300000, 200000, 500000);

        $cartes = $this->cartes((string) $this->cacao->id, (string) $this->campagneCacao->id);

        $this->assertSame(
            500000.0,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            'Le total doit valoir espèces + push, et rien de plus.'
        );
    }

    /**
     * 🔴 LE CŒUR DU CHANGEMENT : un impayé ne gonfle plus le total.
     *
     * L'achat non réglé porte un montant de sacs ÉLEVÉ et un règlement NUL. Si
     * le total le comptait — c'est-à-dire s'il lisait encore
     * `purchase_items.amount` —, l'écart sauterait aux yeux.
     *
     * @test
     */
    public function un_achat_impaye_n_entre_pas_dans_le_total(): void
    {
        $this->achat($this->campagneCacao, 'PAYE', 300000, 200000, 500000);
        $this->achat($this->campagneCacao, 'IMPAYE', 0, 0, 9000000);

        $cartes = $this->cartes((string) $this->cacao->id, (string) $this->campagneCacao->id);

        $this->assertSame(
            500000.0,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            'Un achat non réglé ne fait pas partie du montant acheté affiché. '
            . 'Si le total vaut 9 500 000, la carte somme encore purchase_items.amount '
            . 'sans filtre de statut — la définition d\'avant.'
        );
    }

    /**
     * Les trois lignes de la carte se recoupent enfin, et c'est désormais une
     * PROPRIÉTÉ DE L'ÉCRAN, plus une coïncidence du montage.
     *
     * @test
     */
    public function les_deux_lignes_de_reglement_composent_le_total(): void
    {
        $this->achat($this->campagneCacao, 'PAYE', 300000, 200000, 500000);
        $this->achat($this->campagneCacao, 'IMPAYE', 0, 0, 9000000);

        $cartes = $this->cartes((string) $this->cacao->id, (string) $this->campagneCacao->id);

        $total = $this->montant($cartes->calculateTotalPurchaseAmount());
        $especes = $this->montant($cartes->calculateAmountPaidInCash());
        $push = $this->montant($cartes->calculateTotalPurchaseDelegateCard());

        $this->assertSame($total, $especes + $push, 'Total = Espèces + Push, par définition.');
    }

    /**
     * « Tout » additionne les deux spéculations.
     *
     * Sur « Tout », le sélecteur range « year_id = 0 » : aucune campagne n'est
     * imposée, et les cartes couvrent toutes celles en cours.
     *
     * @test
     */
    public function tout_additionne_le_cacao_et_le_cafe(): void
    {
        $this->achat($this->campagneCacao, 'PAYE', 300000, 200000, 500000);
        $this->achat($this->campagneCafe, 'PAYE', 100000, 50000, 150000);

        $cartes = $this->cartes('tout', 0);

        $this->assertSame(
            650000.0,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            '« Tout » doit additionner les deux produits, pas retomber sur le cacao seul.'
        );
    }

    /** Un produit choisi reste borné à ce produit. @test */
    public function un_produit_choisi_exclut_l_autre(): void
    {
        $this->achat($this->campagneCacao, 'PAYE', 300000, 200000, 500000);
        $this->achat($this->campagneCafe, 'PAYE', 100000, 50000, 150000);

        $cartes = $this->cartes((string) $this->cacao->id, (string) $this->campagneCacao->id);

        $this->assertSame(
            500000.0,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            'Choisir le cacao doit exclure le café.'
        );
    }

    /**
     * Le total s'arrête à la campagne en cours : une campagne clôturée n'y
     * entre pas, même si ses achats ont été réglés.
     *
     * @test
     */
    public function une_campagne_cloturee_n_entre_pas_dans_le_total(): void
    {
        $this->achat($this->campagneCacao, 'PAYE', 300000, 200000, 500000);
        $this->achat($this->campagneCacaoClose, 'PAYE', 7000000, 1000000, 8000000);

        $cartes = $this->cartes((string) $this->cacao->id, (string) $this->campagneCacao->id);

        $this->assertSame(
            500000.0,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            'Le total porte sur la campagne active, pas sur tout l\'historique.'
        );
    }

    // ------------------------------------------------------------------------
    // LA LIGNE DÉPÔT-VENTE, QUI SUIT LA RÈGLE INVERSE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LA SEULE LIGNE DE LA CARTE À COUVRIR TOUTES LES CAMPAGNES, ET C'EST
     * VOULU. Une dette ne s'éteint pas quand la campagne se ferme : les autres
     * lignes répondent à « combien sur cette campagne ? », celle-ci à
     * « combien reste-t-il dû ? ».
     *
     * On le fige ICI, à côté de la règle du total, pour que les deux se lisent
     * ensemble : c'est leur différence qui surprend, pas chacune prise seule.
     *
     * @test
     */
    public function le_depot_vente_non_regle_couvre_toutes_les_campagnes(): void
    {
        $ancien = $this->achat($this->campagneCacaoClose, 'IMPAYE', 0, 0, 400000);
        $recent = $this->achat($this->campagneCacao, 'IMPAYE', 0, 0, 100000);

        // ⚠️ `agribusiness_id`, `farmer_id` et `due_date` n'ont pas de valeur
        // par défaut en base : on les renseigne comme le fait le code métier.
        // Aucune des trois n'entre dans le calcul — seule compte l'EXISTENCE
        // d'une ligne de dépôt-vente rattachée à l'achat.
        foreach ([$ancien, $recent] as $achat) {
            Depotvente::create([
                'purchase_id' => $achat->id,
                'agribusiness_id' => $this->delegue->agribusiness_id,
                'farmer_id' => $achat->farmer_id,
                'due_date' => date('Y-m-d'),
            ]);
        }

        $cartes = $this->cartes((string) $this->cacao->id, (string) $this->campagneCacao->id);

        $this->assertSame(
            500000.0,
            $this->montant($cartes->calculateTotalUnpaidDepotVenteAmount()),
            'La dette d\'une campagne clôturée reste due. Si le montant vaut 100 000, '
            . 'la carte s\'est refermée sur la campagne en cours : la dette disparaîtrait '
            . 'de l\'écran à chaque ouverture de campagne, sans qu\'un franc ait été payé.'
        );
    }
}
