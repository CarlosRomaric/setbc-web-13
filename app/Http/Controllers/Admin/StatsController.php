<?php

namespace App\Http\Controllers\Admin;

use App\Models\Year;
use App\Models\Purchase;
use Illuminate\Http\Request;
use App\Actions\GetSelectedYear;
use App\Services\StatsService;
use App\Http\Controllers\Controller;


class StatsController extends Controller
{
    public $year;
    public $year_id;
    public $total_purchases_weight;

    public function __construct()
    {
        $this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;
    }

    /**
     * ============================================================================
     *  LA CAMPAGNE À IMPOSER AUX CARTES FINANCIÈRES — ET « null » SUR « TOUT »
     * ============================================================================
     *
     * Les cartes « Montant total acheté », « Espèces » et « Push » acceptent
     * DEUX réponses, et les deux sont utiles :
     *
     *   - un identifiant de campagne : on se borne à celle-là ;
     *   - `null` : le service prend alors TOUTES les campagnes en cours, tous
     *     produits confondus (voir StatsService::campagnesDuTableauDeBord()).
     *
     * ----------------------------------------------------------------------------
     *  🐞 CE QUE CE PETIT AIGUILLAGE RÉPARE
     * ----------------------------------------------------------------------------
     *
     * En QA comme en production, il y a TOUJOURS exactement DEUX campagnes en
     * cours : une cacao et une café. Jamais deux du même produit.
     *
     * Quand l'utilisateur choisit « Tout » dans le filtre produit,
     * DashboardController::dashboard_speculation() cherche la campagne en cours
     * du produit « tout » — qui n'existe pas — et range donc `year_id = 0` en
     * session. GetSelectedYear, lui, traduit ce zéro par « la campagne CACAO ».
     *
     * Résultat : « Tout » n'affichait que le cacao. Le café disparaissait des
     * trois cartes SANS LE MOINDRE SIGNE — le montant lu restait un vrai total
     * cacao, plausible, simplement incomplet. C'est le pire genre d'erreur : un
     * chiffre faux qui a l'air juste.
     *
     * ⚠️ NE PAS « CORRIGER » PLUTÔT GetSelectedYear : cette action est appelée
     * depuis une vingtaine d'endroits (modèles, tables Livewire, stocks) qui
     * attendent tous un objet Year et feraient une erreur fatale sur `null`. La
     * décision « aucune campagne imposée » se prend donc ICI, au seul endroit
     * qui sait de quelle carte il s'agit.
     *
     * @return mixed L'identifiant de la campagne, ou null pour « toutes celles
     *               en cours ».
     */
    private function campagneDesCartesFinancieres()
    {
        $speculationId = session()->get('speculation_id', 'tout');

        // `null` compte comme « Tout » : la session n'a pas toujours été écrite,
        // et un produit non choisi ne doit surtout pas se refermer sur le cacao.
        if (is_null($speculationId) || $speculationId === 'tout') {
            return null;
        }

        return $this->year_id;
    }

    public function calculateTotalnumberBags(Request $request)
    {
        $this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;

        $result = (new StatsService())->bagsCount(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id'),
            $this->year_id
        );

        return response()->json(['result' => $result]);
    }

    /**
     * Diagnostic : liste les codes de sacs (purchase_items.code) présents dans
     * plus d'une spéculation parmi les campagnes actives (state = 1).
     * Explique l'écart « Cacao + Café > TOUT » de la card « Nombre de sacs » :
     * ces codes sont comptés dans chaque total par spéculation mais une seule
     * fois dans TOUT (COUNT DISTINCT sur l'union). SQL volontairement portable
     * (MySQL local / SQL Server prod) : pas de GROUP_CONCAT.
     */
    public function sharedBagCodes()
    {
        $data = (new StatsService())->sharedBagCodes();

        return view('backend.diagnostic.shared-bag-codes', [
            'total'   => $data['total'],
            'details' => $data['details'],
        ]);
    }

    public function calculateTotalnumberBagsYearActive(Request $request)
    {
        $year = (new GetSelectedYear())->run();

        // Prioritize query parameter over session for agribusiness_id
        $agribusinessId = $request->get('agribusiness_id') ?? session()->get('agribusiness_id');

        $result = (new StatsService())->bagsCountCurrentYear(
            auth()->user(),
            $agribusinessId,
            session()->get('speculation_id'),
            $year->id
        );

        return response()->json(['result' => $result]);
    }

    public function calculateTotalnumberBagsYearOld(Request $request, $yearId)
    {
        $year = Year::find($yearId);

        $result = (new StatsService())->bagsCountForYear(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id'),
            $year->id
        );

        return response()->json(['result' => $result]);
    }

    public function calculateTotalPurchaseWeight()
    {
        $result = (new StatsService())->totalPurchaseWeightTons(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id', 'tout')
        );

        return response()->json(['result' => $result]);
    }

    public function calculateTotalPurchase(Request $request)
    {
        $this->year = (new GetSelectedYear())->run();

        // Prioritize query parameter over session for agribusiness_id
        $agribusinessId = $request->get('agribusiness_id') ?? session()->get('agribusiness_id');

        $result = (new StatsService())->totalPurchaseCount(
            auth()->user(),
            $agribusinessId,
            session()->get('speculation_id'),
            $this->year->id
        );

        return response()->json(['result' => $result]);
    }

    public function calculateTotalPurchaseYearOld($yearId)
    {
        $this->year = Year::find($yearId);

        $result = (new StatsService())->totalPurchaseCountForYear(
            auth()->user(),
            session()->get('agribusiness_id'),
            $this->year->id
        );

        return response()->json(['result' => $result]);
    }




    public function calculateTotalPurchaseWeightDay()
    {
        $result = (new StatsService())->totalPurchaseWeightDayTons(
            auth()->user(),
            session()->get('speculation_id', 'tout')
        );

        return response()->json(['result' => $result]);
    }

    public function calculateTotalPurchaseWeightMonth()
    {
        $result = (new StatsService())->totalPurchaseWeightMonthTons(
            auth()->user(),
            session()->get('speculation_id', 'tout')
        );

        return response()->json(['result' => $result]);
    }

    public function calculateAchatAttendue()
    {
        $achat_attendue = (new StatsService())->expectedPurchaseRate(
            auth()->user(),
            session()->get('speculation_id', 'tout')
        );

        return response()->json(['result' => $achat_attendue]);
    }

    /**
     * Cartes « Coopératives créées » et « Coopératives actives » du dashboard.
     *  - created : nombre total de coopératives dans le périmètre du rôle ;
     *  - active  : coopératives ayant au moins un achat sur la/les campagne(s) EN COURS
     *              (state = 1) de la spéculation sélectionnée
     *              (TOUT = toutes les campagnes en cours).
     *
     * Chaque coopérative n'est comptée qu'une seule fois (whereExists).
     *
     * Périmètre : ADMIN / DEVELOPER / PANELYS = global ; DELEGATION = sa délégation ;
     * autres rôles = leur propre coopérative.
     */
    public function countCooperatives()
    {
        return response()->json(
            (new StatsService())->cooperativeCounts(auth()->user(), session()->get('speculation_id'))
        );
    }

    public function calculateTotalPurchaseWeightAgribusiness($without_year = null)
    {
        $result = (new StatsService())->totalPurchaseWeightByAgribusiness(
            auth()->user(),
            session()->get('speculation_id', 'tout'),
            $without_year
        );

        return response()->json(['result' => $result]);
    }

    public function total_stock_loading()
    {
        return (new StatsService())->totalStockLoadingWeight(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id', 'tout')
        );
    }

    public function calculateActualStock()
    {
        return response()->json([
            'result' => (new StatsService())->actualStockTons(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    /**
     * Calcule la somme totale des poids des chargements pour la campagne en cours
     */
    public function calculateTotalStockLoaded()
    {
        return response()->json([
            'result' => (new StatsService())->totalStockLoadedTons(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    /**
     * Calcule le nombre total de chargements pour la campagne en cours
     */
    public function calculateNumberOfChargements()
    {
        return response()->json([
            'result' => (new StatsService())->chargementsCount(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    /**
     * Calcule le volume total des chargements en tonnes pour la campagne en cours
     */
    public function calculateTotalChargementWeight()
    {
        return response()->json([
            'result' => (new StatsService())->totalChargementWeightTons(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    /**
     * Calcule le montant total des paiements en attente pour la campagne en cours
     */
    public function calculateTotalPendingPaymentAmount()
    {
        return response()->json([
            'result' => (new StatsService())->pendingPaymentAmount(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    /**
     * Calcule le montant total des dépôts vente non réglés pour la campagne en cours
     */
    public function calculateTotalUnpaidDepotVenteAmount()
    {
        return response()->json([
            'result' => (new StatsService())->unpaidDepotVenteAmount(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    public function calculateTotalPaiementFailedWeight()
    {
        $user = auth()->user();
        $speculation_id = session()->get('speculation_id', 'tout');
        $isCoopProfile = !in_array($user->type, ['CONSEIL', 'DELEGATION', 'AUTRES']);

        if ($isCoopProfile) {
            // Profils rattachés à une coopérative : une coop est requise.
            if (!$user->agribusiness) {
                return response()->json(['error' => 'Utilisateur non associé à une coopérative.'], 403);
            }

            $yearId = null;
            if ($speculation_id !== 'tout') {
                $yearId = Year::enCours()->where('speculation_id', $speculation_id)->get()->first()->id;
            }

            $paiementFailedWeight = (new StatsService())->failedPaymentWeight($user->agribusiness->id, $yearId);
        } else {
            // Profils CONSEIL / DELEGATION / AUTRES.
            if ($speculation_id !== 'tout') {
                $year = Year::enCours()->where('speculation_id', $speculation_id)->first();
                if (!$year) {
                    return response()->json(['error' => 'Aucune campagne active trouvée pour cette spéculation.'], 404);
                }

                if (!$user->agribusiness) {
                    return response()->json(['error' => 'Utilisateur non associé à une coopérative.'], 403);
                }

                $paiementFailedWeight = (new StatsService())->failedPaymentWeight($user->agribusiness->id, $year->id);
            } else {
                // 'tout' : agrégat global de tous les délégués sur les campagnes actives.
                $paiementFailedWeight = (new StatsService())->failedPaymentWeight(null, null);
            }
        }

        // Résultat rendu en kilogrammes (poids stocké en grammes).
        return response()->json(['result' => number_format($paiementFailedWeight / 1000, 3)]);
    }

    public function paiementFailedTotalAmount()
    {
        return response()->json([
            'result' => (new StatsService())->failedPaymentTotalAmount(
                auth()->user(),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }


    public function calculateTotalDepositSaleAmount()
    {
        return response()->json([
            'result' => (new StatsService())->depositSaleTotalAmount(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout'),
                $this->year_id
            ),
        ]);
    }


    public function calculateTotalPurchaseWeightSaleDeposit()
    {
        try {
            $result = (new StatsService())->totalDepotVenteWeightTons(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            );

            return response()->json(['result' => $result]);
        } catch (\Exception $e) {
            \Log::error('Error calculating total deposit sale weight', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'An error occurred while calculating the total deposit sale weight'], 500);
        }
    }

    public function calculateTotalPurchaseDelegateCard()
    {
        $amountPaidOnCard = (new StatsService())->delegateCardPaidAmount(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id', 'tout'),
            $this->campagneDesCartesFinancieres()
        );

        return response()->json(['result' => format_amount($amountPaidOnCard)]);
    }

    public function total_purchase_delegue_carte()
    {
        return (new StatsService())->delegateCardPushAmount(auth()->user(), $this->year_id);
    }

    public function calculateAmountPaidInCash()
    {
        $amountPaidInCash = (new StatsService())->cashPaidAmount(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id', 'tout'),
            $this->campagneDesCartesFinancieres()
        );

        return response()->json(['result' => format_amount($amountPaidInCash)]);
    }

    public function getPurchaseStats(Request $request, $year)
    {
        $compagne_id = $request->compagne_id;
        $agribusiness_id = auth()->user()->agribusiness_id;
        $delegation_id = auth()->user()->delegation_id;

        $amounts = Purchase::statPurchaseAmountByYear($year, $compagne_id, $agribusiness_id, $delegation_id);
        $weights = Purchase::statPurchaseWeightByYear($year, $compagne_id, $agribusiness_id, $delegation_id);

        return response()->json([
            'amounts' => $amounts,
            'weights' => $weights,
        ]);
    }


    public function calculateWeightOfflinePurchases()
    {
        $paiementOfflineWeight = (new StatsService())->offlinePurchasesWeight(
            auth()->user(),
            session()->get('agribusiness_id'),
            session()->get('speculation_id', 'tout')
        );

        // Résultat rendu en kilogrammes (poids stocké en grammes).
        return response()->json(['result' => number_format($paiementOfflineWeight / 1000, 3)]);
    }


    // ------------------------------------------------------------------------
    // LES INDICATEURS DU TABLEAU DE BORD DU CONSEIL
    // ------------------------------------------------------------------------

    /**
     * ⚠️ CES TROIS POINTS D'ENTRÉE RENDENT LE NOMBRE BRUT, NON FORMATÉ.
     *
     * Le séparateur de milliers est posé par le navigateur (public/js/stats.js),
     * en un seul endroit pour tout le tableau de bord. Le poser ici AUSSI
     * donnerait des chaînes déjà espacées que le formatage côté client ne saurait
     * plus relire — c'est ce qui produisait les « 114500 » non séparés à côté de
     * valeurs correctement présentées.
     */
    public function calculateTotalChargementDay()
    {
        return response()->json([
            'result' => (new StatsService())->loadedWeightDayTons(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    public function calculateTotalChargementMonth()
    {
        return response()->json([
            'result' => (new StatsService())->loadedWeightMonthTons(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout')
            ),
        ]);
    }

    /**
     * Le montant total acheté, en FCFA, sur la campagne sélectionnée.
     *
     * ⚠️ C'EST, PAR DÉFINITION, « ESPÈCES » + « PUSH » — les deux lignes
     * affichées juste en dessous (règle du 30/09/2026). Ce qui n'est pas encore
     * réglé n'y entre pas : cela se lit sur la ligne « Dépôt-vente (Non réglé) »,
     * qui, elle, couvre TOUTES les campagnes de la spéculation, parce qu'une
     * dette ne s'éteint pas quand la campagne se ferme.
     */
    public function calculateTotalPurchaseAmount()
    {
        return response()->json([
            'result' => (new StatsService())->purchasedAmount(
                auth()->user(),
                session()->get('agribusiness_id'),
                session()->get('speculation_id', 'tout'),
                $this->campagneDesCartesFinancieres()
            ),
        ]);
    }

    public function countImpactedFarmers()
    {
        return response()->json(
            (new StatsService())->impactedFarmerCounts(auth()->user(), session()->get('speculation_id'))
        );
    }
}
