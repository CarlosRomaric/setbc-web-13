<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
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
 *  « TOUT » VEUT DIRE LES DEUX PRODUITS, PAS SEULEMENT LE CACAO
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  🐞 LE CAFÉ DISPARAISSAIT DES TROIS CARTES FINANCIÈRES
 * ----------------------------------------------------------------------------
 *
 * En QA comme en production, il y a TOUJOURS exactement deux campagnes en
 * cours : une cacao et une café. Jamais deux du même produit.
 *
 * Le sélecteur de produit range en session la campagne du produit choisi
 * (DashboardController::dashboard_speculation). Sur « Tout », il cherche la
 * campagne du produit « tout » — qui n'existe pas — et écrit donc
 * « year_id = 0 ». GetSelectedYear traduit ce zéro par « la campagne CACAO ».
 *
 * Les cartes « Montant total acheté », « Espèces » et « Push » recevaient donc
 * une campagne UNIQUE, celle du cacao, alors que l'utilisateur avait demandé
 * les deux produits.
 *
 * ⚠️ RIEN NE LE SIGNALAIT, et c'est ce qui rend ce défaut coûteux : le montant
 * affiché restait un vrai total cacao, parfaitement plausible. Il était
 * simplement incomplet. Un chiffre faux qui a l'air juste ne se découvre que
 * par hasard, ou par un test comme celui-ci.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LE TEST PASSE PAR LE CONTRÔLEUR, ET NON PAR LE SERVICE
 * ----------------------------------------------------------------------------
 *
 * Parce que le défaut n'est PAS dans le service. StatsService sait déjà couvrir
 * toutes les campagnes en cours quand on ne lui impose aucune campagne : c'est
 * le contrôleur qui lui en imposait une, toujours, même sur « Tout ».
 *
 * Un test écrit au niveau du service serait donc resté VERT pendant que l'écran,
 * lui, montrait un chiffre amputé. On monte d'un cran exprès.
 *
 * ⚠️ ON N'APPELLE PAS LA ROUTE HTTP : elle traverse l'authentification et les
 * permissions, qui vivent en base et diffèrent d'un environnement à l'autre. On
 * instancie le contrôleur — ce que fait Laravel — après avoir posé la session.
 */
class FiltreToutCouvreLesDeuxSpeculationsTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Speculation $cafe;
    private Year $campagneCacao;
    private Year $campagneCafe;
    private User $delegue;
    private User $conseil;

    /** Le montant d'un achat cacao, et celui d'un achat café. Volontairement
     *  différents : si le café tombait, un total identique passerait inaperçu. */
    private const MONTANT_CACAO = 1000000.0;
    private const MONTANT_CAFE = 250000.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();

        // Le décor réel : UNE campagne en cours par produit, deux en tout.
        $this->cacao = Speculation::factory()->cacao()->create();
        $this->cafe = Speculation::factory()->cafe()->create();

        $this->campagneCacao = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->campagneCafe = Year::factory()->current()->forSpeculation($this->cafe)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->create(['delegation_id' => $delegation->id]);

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        // CONSEIL : profil NATIONAL, dont le périmètre est le pays entier. Ce
        // n'est pas un profil régional — celui-là, c'est DELEGATION.
        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->achat($this->campagneCacao, self::MONTANT_CACAO);
        $this->achat($this->campagneCafe, self::MONTANT_CAFE);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /**
     * Un achat payé, réglé pour moitié en espèces et pour moitié par Push.
     *
     * Les trois cartes lisent des colonnes différentes du MÊME achat :
     * « Montant total acheté » lit purchase_items.amount, « Espèces » lit
     * purchases.cash_amount, « Push » lit purchases.amount_push. On les
     * renseigne toutes les trois pour que les trois cartes aient de quoi
     * compter.
     */
    private function achat(Year $campagne, float $montant): Purchase
    {
        $achat = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($this->delegue)
            ->forYear($campagne)
            ->create([
                'status' => 'PAYE',
                'cash_amount' => $montant / 2,
                'amount_push' => $montant / 2,
            ]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => $montant,
        ]);

        return $achat;
    }

    /**
     * Le contrôleur tel que Laravel le construit, session déjà posée.
     *
     * ⚠️ L'ORDRE COMPTE : le constructeur de StatsController résout la campagne
     * de session. Construire le contrôleur AVANT d'écrire la session lui ferait
     * lire la précédente, et le test mesurerait autre chose que ce qu'il croit.
     *
     * @param mixed $speculationId L'id du produit choisi, ou 'tout'.
     * @param mixed $yearId        Ce que le sélecteur range en session : la
     *                             campagne du produit, ou 0 sur « Tout ».
     */
    private function cartes(User $utilisateur, $speculationId, $yearId): StatsController
    {
        $this->actingAs($utilisateur);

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

        // Les cartes « Espèces » et « Push » passent par format_amount(), qui
        // sépare les milliers par une espace. On la retire pour comparer.
        return (float) str_replace(' ', '', (string) $donnees['result']);
    }

    // ------------------------------------------------------------------------
    // CE QUE « TOUT » DOIT MONTRER
    // ------------------------------------------------------------------------

    public function test_le_montant_total_achete_couvre_le_cacao_et_le_cafe_sur_tout(): void
    {
        $cartes = $this->cartes($this->conseil, 'tout', 0);

        $this->assertSame(
            self::MONTANT_CACAO + self::MONTANT_CAFE,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            "Sur « Tout », le montant total acheté doit additionner les deux produits. "
            . "S'il vaut exactement le montant cacao, le café est retombé dans le trou : "
            . "le sélecteur range « year_id = 0 » et GetSelectedYear le traduit en campagne cacao."
        );
    }

    public function test_les_especes_couvrent_le_cacao_et_le_cafe_sur_tout(): void
    {
        $cartes = $this->cartes($this->conseil, 'tout', 0);

        $this->assertSame(
            (self::MONTANT_CACAO + self::MONTANT_CAFE) / 2,
            $this->montant($cartes->calculateAmountPaidInCash()),
            "« Espèces » doit suivre le même filtre produit que le total affiché au-dessus."
        );
    }

    public function test_le_push_couvre_le_cacao_et_le_cafe_sur_tout(): void
    {
        $cartes = $this->cartes($this->conseil, 'tout', 0);

        $this->assertSame(
            (self::MONTANT_CACAO + self::MONTANT_CAFE) / 2,
            $this->montant($cartes->calculateTotalPurchaseDelegateCard()),
            "« Push » doit suivre le même filtre produit que le total affiché au-dessus."
        );
    }

    /**
     * Le vrai garde-fou : les trois cartes doivent répondre du MÊME ensemble
     * d'achats. Un chiffre juste pris seul ne prouve rien ; c'est l'écart entre
     * deux cartes voisines qui révèle qu'elles ne parlent pas de la même chose.
     */
    public function test_les_trois_cartes_parlent_du_meme_ensemble_d_achats(): void
    {
        $cartes = $this->cartes($this->conseil, 'tout', 0);

        $total = $this->montant($cartes->calculateTotalPurchaseAmount());
        $especes = $this->montant($cartes->calculateAmountPaidInCash());
        $push = $this->montant($cartes->calculateTotalPurchaseDelegateCard());

        $this->assertSame(
            $total,
            $especes + $push,
            "Total = Espèces + Push est désormais la DÉFINITION de la carte (règle du "
            . "30/09/2026), et non plus une coïncidence du montage. Ce que ce test mesure "
            . "ici reste le PÉRIMÈTRE commun : si l'égalité tombe sur « Tout » alors qu'elle "
            . "tient ailleurs, c'est que les trois cartes ne résolvent pas les campagnes de "
            . "la même façon. Voir MontantTotalAcheteEstEspecesPlusPushTest pour la règle."
        );
    }

    // ------------------------------------------------------------------------
    // CE QU'UN PRODUIT CHOISI DOIT MONTRER — LA CORRECTION NE DOIT RIEN ÉLARGIR
    // ------------------------------------------------------------------------

    public function test_un_produit_choisi_reste_borne_a_ce_produit(): void
    {
        $cartes = $this->cartes($this->conseil, (string) $this->cacao->id, (string) $this->campagneCacao->id);

        $this->assertSame(
            self::MONTANT_CACAO,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            "Choisir le cacao doit exclure le café. Si le total vaut la somme des deux, la "
            . "correction de « Tout » a débordé sur le cas nominal — c'est le risque exact "
            . "de ce genre de changement."
        );
    }

    public function test_le_cafe_choisi_montre_le_cafe_et_lui_seul(): void
    {
        $cartes = $this->cartes($this->conseil, (string) $this->cafe->id, (string) $this->campagneCafe->id);

        $this->assertSame(
            self::MONTANT_CAFE,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            "Le café choisi ne doit montrer que le café. ⚠️ Ce cas-là était déjà correct "
            . "AVANT la correction : on le fige pour qu'il le reste."
        );
    }

    /**
     * Le cas limite qui a créé le défaut : la session ne porte AUCUN produit.
     *
     * Cela arrive à la première ouverture du tableau de bord, avant tout clic sur
     * le sélecteur. Un produit non choisi ne doit pas se refermer sur le cacao.
     */
    public function test_une_session_sans_produit_couvre_les_deux(): void
    {
        $this->actingAs($this->conseil);

        session()->forget('speculation_id');
        session()->forget('year_id');
        session()->forget('agribusiness_id');

        $cartes = app(StatsController::class);

        $this->assertSame(
            self::MONTANT_CACAO + self::MONTANT_CAFE,
            $this->montant($cartes->calculateTotalPurchaseAmount()),
            "Sans produit choisi, les cartes doivent couvrir tout ce qui est en cours."
        );
    }
}
