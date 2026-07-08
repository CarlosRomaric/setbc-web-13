<?php

namespace App\Http\Controllers\Admin;

use Log;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\PurchaseItem;

use App\Models\Chargement;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Models\PaiementFailed;
use App\Models\User;

use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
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

    public function calculateTotalnumberBags(Request $request)
    {
        $this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $speculationId = session()->get('speculation_id');

            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', auth()->user()->agribusiness->id);

            if ($speculationId !== 'tout') {
                $speculationIdValue = $speculationId === null ? Speculation::first()->id : $speculationId;
                $query->where('years.speculation_id', $speculationIdValue);
            }

            $total_bags = $query->count(DB::raw('DISTINCT purchase_items.code'));

            // Calculer les chargements de manière optimisée
            $queryChargement = DB::table('chargement_items')
                ->join('chargements', 'chargement_items.chargement_id', '=', 'chargements.id')
                ->join('users', 'chargements.user_id', '=', 'users.id')
                ->join('years', 'chargements.year_id', '=', 'years.id')
                ->where('chargements.status', 'Terminé')
                ->where('users.agribusiness_id', auth()->user()->agribusiness_id);

            if ($speculationId !== 'tout') {
                $speculationIdValue = $speculationId === null ? Speculation::first()->id : $speculationId;
                $queryChargement->where('years.speculation_id', $speculationIdValue);
            }

            $total_bags_chargements = $queryChargement->count();

            $remaining_bags = $total_bags - $total_bags_chargements;

            // If negative, return 0 instead
            return response()->json(['result' => max(0, $remaining_bags)]);
        } elseif (!is_null(session()->get('agribusiness_id'))) {
            // Handle users (CONSEIL or DELEGATION) viewing a specific agribusiness
            $speculationId = session()->get('speculation_id');

            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', session()->get('agribusiness_id'));

            if ($speculationId !== 'tout') {
                $speculationIdValue = $speculationId === null ? Speculation::first()->id : $speculationId;
                $query->where('years.speculation_id', $speculationIdValue);
            }

            $total_bags = $query->count(DB::raw('DISTINCT purchase_items.code'));

            return response()->json(['result' => $total_bags]);
        } else {
            $speculation_id = session()->get('speculation_id');
            $delegationId = trim(auth()->user()->delegation_id);

            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId !== '') {
                $query->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($speculation_id !== 'tout') {
                $query->where('purchases.year_id', $this->year_id);
            } else {
                $query->where('years.state', 1);
            }

            $total_bags = $query->count(DB::raw('DISTINCT purchase_items.code'));

            return response()->json(['result' => $total_bags]);
        }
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
        // 1) Codes partagés entre au moins deux spéculations (campagnes actives).
        $sharedCodes = DB::table('purchase_items as pi')
            ->join('purchases as p', 'pi.purchase_id', '=', 'p.id')
            ->join('years as y', 'p.year_id', '=', 'y.id')
            ->where('y.state', 1)
            ->whereNotNull('pi.code')
            ->groupBy('pi.code')
            ->havingRaw('COUNT(DISTINCT y.speculation_id) > 1')
            ->pluck('pi.code')
            ->toArray();

        // 2) Détail (spéculation, campagne, référence d'achat) pour ces codes.
        $details = collect();
        if (!empty($sharedCodes)) {
            $details = DB::table('purchase_items as pi')
                ->join('purchases as p', 'pi.purchase_id', '=', 'p.id')
                ->join('years as y', 'p.year_id', '=', 'y.id')
                ->join('speculations as s', 'y.speculation_id', '=', 's.id')
                ->where('y.state', 1)
                ->whereIn('pi.code', $sharedCodes)
                ->orderBy('pi.code')
                ->select('pi.code', 's.speculation_name', 'y.name as year_name', 'p.reference as purchase_reference')
                ->get()
                ->groupBy('code');
        }

        return view('backend.diagnostic.shared-bag-codes', [
            'total'   => count($sharedCodes),
            'details' => $details,
        ]);
    }

    public function calculateTotalnumberBagsYearActive(Request $request)
    {
        $year = (new GetSelectedYear())->run();
        $yearId = $year->id;
        $speculationId = session()->get('speculation_id');

        // Prioritize query parameter over session for agribusiness_id
        $agribusinessId = $request->get('agribusiness_id') ?? session()->get('agribusiness_id');

        $query = PurchaseItem::query()
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('years', 'purchases.year_id', '=', 'years.id');

        /**
         * If agribusiness_id is explicitly provided (from query param or session), use it
         */
        if (!is_null($agribusinessId)) {
            $query->where('users.agribusiness_id', $agribusinessId);
        }
        /**
         * ADMIN / ADG / SUPERVISEUR
         */
        elseif (
            auth()->user()->isAgribusinessAdmin() ||
            auth()->user()->isAgribusinessAdg() ||
            auth()->user()->isAgribusinessAdminSupervieur()
        ) {
            $query->where('users.agribusiness_id', auth()->user()->agribusiness->id);
        }
        /**
         * AUTRES PROFILS (delegation)
         */
        else {
            $delegationId = trim(auth()->user()->delegation_id);

            if ($delegationId !== '') {
                $query->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                      ->where('agribusinesses.delegation_id', $delegationId);
            }
        }

        /**
         * Filtre année / spéculation
         */
        if ($speculationId !== 'tout') {
            $query->where('purchases.year_id', $yearId);
        } else {
            $query->where('years.state', 1);
        }

        /**
         * COUNT DISTINCT pour éviter les doublons
         */
        $totalBags = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('years', 'purchases.year_id', '=', 'years.id')
            ->when(!is_null($agribusinessId), function ($query) use ($agribusinessId) {
                return $query->where('users.agribusiness_id', $agribusinessId);
            })
            ->when(
                is_null($agribusinessId) && (
                    auth()->user()->isAgribusinessAdmin() ||
                    auth()->user()->isAgribusinessAdg() ||
                    auth()->user()->isAgribusinessAdminSupervieur()
                ),
                function ($query) {
                    return $query->where('users.agribusiness_id', auth()->user()->agribusiness->id);
                }
            )
            ->when(
                is_null($agribusinessId) &&
                !(auth()->user()->isAgribusinessAdmin() ||
                  auth()->user()->isAgribusinessAdg() ||
                  auth()->user()->isAgribusinessAdminSupervieur()),
                function ($query) {
                    $delegationId = trim(auth()->user()->delegation_id);
                    if ($delegationId !== '') {
                        return $query->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                                     ->where('agribusinesses.delegation_id', $delegationId);
                    }
                    return $query;
                }
            )
            ->when($speculationId !== 'tout', function ($query) use ($yearId) {
                return $query->where('purchases.year_id', $yearId);
            }, function ($query) {
                return $query->where('years.state', 1);
            })
            ->count(DB::raw('DISTINCT purchase_items.code'));

        return response()->json(['result' => $totalBags]);
    }

    public function calculateTotalnumberBagsYearOld(Request $request, $yearId)
    {
        $year = Year::find($yearId);
        $yearId = $year->id;

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $speculationId = session()->get('speculation_id');

            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', auth()->user()->agribusiness->id)
                ->where('years.id', $yearId);

            if ($speculationId !== 'tout') {
                $speculationIdValue = $speculationId === null ? Speculation::first()->id : $speculationId;
                $query->where('years.speculation_id', $speculationIdValue);
            }

            $total_bags = $query->count(DB::raw('DISTINCT purchase_items.code'));

            return response()->json(['result' => $total_bags]);
        } elseif (!is_null(session()->get('agribusiness_id')) && auth()->user()->type == "CONSEIL") {
            $speculationId = session()->get('speculation_id');

            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', session()->get('agribusiness_id'))
                ->where('years.id', $yearId);

            if ($speculationId !== 'tout') {
                $speculationIdValue = $speculationId === null ? Speculation::first()->id : $speculationId;
                $query->where('years.speculation_id', $speculationIdValue);
            }

            $total_bags = $query->count(DB::raw('DISTINCT purchase_items.code'));

            return response()->json(['result' => $total_bags]);
        } else {
            $speculation_id = session()->get('speculation_id');
            $delegationId = trim(auth()->user()->delegation_id);

            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->where('years.id', $yearId);

            if ($delegationId !== '') {
                $query->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($speculation_id !== 'tout') {
                $query->where('purchases.year_id', $yearId);
            } else {
                $query->where('years.state', 1);
            }

            $total_bags = $query->count(DB::raw('DISTINCT purchase_items.code'));

            return response()->json(['result' => $total_bags]);
        }
    }

    public function calculateTotalPurchaseWeight()
    {
        /*
            $this->year = (new GetSelectedYear())->run();

            $total_purchases_weight = 0; // Initialize as 0

            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    WHERE purchases.year_id = ?
                ", [$this->year->id]);
                $total_purchases_weight = $result[0]->TotalWeight ?? 0;

            } elseif(auth()->user()->type == 'DELEGATION') {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN delegations ON agribusinesses.delegation_id = delegations.id
                    WHERE users.type = 'delegue'
                    AND purchases.year_id = ?
                    AND delegations.id = ?
                ", [$this->year->id, auth()->user()->delegation->id]);
                $total_purchases_weight = $result[0]->TotalWeight ?? 0;

            } else {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    AND purchases.year_id = ?
                ", [auth()->user()->agribusiness->id, $this->year->id]);
                $total_purchases_weight = $result[0]->TotalWeight ?? 0;
            }

            $this->total_purchases_weight = $total_purchases_weight;

            return response()->json(['result' => number_format($total_purchases_weight / 1000, 3)]);
        */
        //dd(session()->get('agribusiness_id'));
        // Récupération de speculation_id de la session
        $speculation_id = session()->get('speculation_id', 'tout');


        // Initialisation de la variable $total_purchases_weight à 0
        $total_purchases_weight = 0;

        // Construction de la condition pour le filtrage par speculation_id
        $speculationCondition = '';
        $params = [];


        if ($speculation_id !== 'tout') {
            // Try to get active year for specific speculation
            $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();

            if (!$activeYear) {
                // Fallback: Try to get Cacao campaign as default
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $activeYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                }

                // If still no active year found, return 0
                if (!$activeYear) {
                    return response()->json(['result' => '0.000']);
                }
            }

            $this->year_id = $activeYear->id;
            $speculationCondition = 'AND years.speculation_id = ? and year_id = ?';
            $params[] = $activeYear->speculation_id;
            $params[] = $this->year_id;
        } else {
            // Handle all active years when 'tout' is selected
            $activeYears = Year::where('state', 1)->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Fallback: Try to get Cacao campaign
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return response()->json(['result' => '0.000']);
                }
            }

            // Build query to include all active years
            $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
            $speculationCondition = "AND purchases.year_id IN ($yearPlaceholders)";
            $params = array_merge($params, $activeYears);
        }


        // Check for specific agribusiness view first (for both CONSEIL and DELEGATION users)
        if (!is_null(session()->get('agribusiness_id'))) {
            // Handle users (CONSEIL or DELEGATION) viewing a specific agribusiness
            $params = array_merge([session()->get('agribusiness_id')], $params);
            $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;

            // Si l'utilisateur a un type 'DELEGATION'
        } elseif (auth()->user()->type == 'DELEGATION') {
            $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN delegations ON agribusinesses.delegation_id = delegations.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE users.type = 'delegue'
                    AND delegations.id = '" . auth()->user()->delegation->id . "'
                    $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;

            // Si l'utilisateur est un administrateur, développeur ou agent Panelys (viewing global data)
        } elseif (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN years ON purchases.year_id = years.id
                WHERE 1=1
                $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;

            // Pour tous les autres types d'utilisateurs (COOPERATIVE users)
        } else {
            $params = array_merge([auth()->user()->agribusiness->id], $params);
            $query = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items

                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id

                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    $speculationCondition
                ";

            // Log::info($query);
            // Log::info($params);

            $result = DB::select($query, $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        }

        // Stockage du poids total des achats calculé
        $this->total_purchases_weight = $total_purchases_weight;

        // Retourne une réponse JSON contenant le poids total des achats en kilogrammes, formaté avec 3 décimales
        return response()->json(['result' => round($total_purchases_weight / 1000, 3)]);
    }

    public function calculateTotalPurchase(Request $request)
    {
        $this->year = (new GetSelectedYear())->run();


        $total_purchases = 0;
        $user = auth()->user();

        // Prioritize query parameter over session for agribusiness_id
        $agribusinessId = $request->get('agribusiness_id') ?? session()->get('agribusiness_id');

        $speculation_id = session()->get('speculation_id');
        if (!is_null($speculation_id)) {
            if ($speculation_id == 'tout') {
                $years = Year::where('state', 1)->pluck('id')->toArray();
            } else {
                $years = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
            }
        } else {
            $speculation_id = Speculation::where('speculation_name', 'Cacao')->get()->first()->id;
            $years = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
        }


        // Check for specific agribusiness view first (from query param or session)
        if (!is_null($agribusinessId)) {

            if (is_array($years)) {
                // SQL Server-safe: Use JOIN with years table instead of whereIn to avoid 2100 parameter limit
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('users.agribusiness_id', $agribusinessId)
                    ->where('years.state', 1)
                    ->count();
            } else {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('users.agribusiness_id', $agribusinessId)
                    ->where('purchases.year_id', $years)
                    ->count();
            }
        } elseif ($user->type == 'DELEGATION') {

            $speculation_id = session()->get('speculation_id');

            if ($speculation_id != 'tout') {

                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                    ->where('delegations.id', $user->delegation->id)
                    ->where('purchases.year_id', $this->year->id)
                    ->count();
            } else {
                // SQL Server-safe: Use JOIN with years table instead of whereIn to avoid 2100 parameter limit
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                    ->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('delegations.id', $user->delegation->id)
                    ->where('years.state', 1)
                    ->count();
            }
        } elseif ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            // Admin/Developer/PanelysAgent viewing global data
            if (is_array($years)) {
                // SQL Server-safe: Use whereHas with years instead of whereIn to avoid 2100 parameter limit
                $total_purchases = Purchase::whereHas('year', function ($query) {
                        $query->where('state', 1);
                    })
                    ->count();
            } else {
                $total_purchases = Purchase::where('year_id', $years)
                    ->count();
            }
        } else {
            // COOPERATIVE users viewing their own data

            $speculation_id = session()->get('speculation_id', 'tout');

            $agribusinessId = auth()->user()->agribusiness->id;
            $type = 'delegue';

            if ($speculation_id !== 'tout') {
                $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

                $query = "
                    SELECT COUNT(*) AS total_count
                    FROM purchases p
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND year_id = ?
                ";

                $params = [$agribusinessId, $type, $this->year_id];
            } else {
                // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
                $query = "
                    SELECT COUNT(*) AS total_count
                    FROM purchases p
                    INNER JOIN years y ON p.year_id = y.id
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND y.state = 1
                ";

                $params = [$agribusinessId, $type];
            }

            $result = DB::select($query, $params);

            $total_purchases = $result[0]->total_count ?? 0;
        }

        return response()->json(['result' => $total_purchases]);
    }

    public function calculateTotalPurchaseYearOld($yearId)
    {
        $this->year = Year::find($yearId);


        $total_purchases = 0;
        $user = auth()->user();


        $speculation_id = $this->year->speculation->id;




        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {

            if (!is_null(session()->get('agribusiness_id'))) {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('users.agribusiness_id', session()->get('agribusiness_id'))
                    ->where('purchases.year_id', $this->year->id)
                    ->count();
            } else {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('purchases.year_id', $this->year->id)
                    ->count();
            }


            //dd($total_purchases);

        } elseif ($user->type == 'DELEGATION') {

            $total_purchases = DB::table('purchases')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                ->where('delegations.id', $user->delegation->id)
                ->where('purchases.year_id', $this->year->id)
                ->count();
        } else {






            $speculationCondition = " And year_id = '" . $this->year->id . "'";



            $agribusinessId = auth()->user()->agribusiness->id;
            $type = 'delegue';

            $query = "
                    SELECT COUNT(*) AS total_count
                    FROM purchases p
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    $speculationCondition
                ";

            $params = [$agribusinessId, $type];

            $result = DB::select($query, $params);

            $total_purchases = $result[0]->total_count ?? 0;
        }

        return response()->json(['result' => $total_purchases]);
    }




    public function calculateTotalPurchaseWeightDay()
    {
        $total_purchases_weight_day = 0;
        $speculation_id = session()->get('speculation_id', 'tout');

        // Handle multiple years when 'tout' is selected
        if ($speculation_id == 'tout') {
            $activeYears = Year::where('state', 1)->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Fallback: Try to get Cacao campaign
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return response()->json(['result' => 0]);
                }
            }
        } else {
            // Get specific year for the selected speculation
            $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
            if (!$activeYear) {
                return response()->json(['result' => 0]);
            }
            $activeYears = [$activeYear->id];
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $total_purchases_weight_day = Purchase::whereIn('year_id', $activeYears)
                ->whereDate('created_at', date('Y-m-d'))
                ->get()
                ->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
        } elseif (auth()->user()->type == 'DELEGATION') {
            $total_purchases_weight_day = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($activeYears) {
                return $total + $agribusiness->users->reduce(function ($total, $users) use ($activeYears) {
                    return $total + $users->purchases()
                        ->whereIn('year_id', $activeYears)
                        ->whereDate('created_at', date('Y-m-d'))
                        ->get()
                        ->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                }, 0);
            }, 0);
        } else {
            $total_purchases_weight_day = auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($activeYears) {
                return $total + $users->purchases()
                    ->whereIn('year_id', $activeYears)
                    ->whereDate('created_at', date('Y-m-d'))
                    ->get()
                    ->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
            }, 0);
        }
        //dd($total_purchases_weight_day);
        return response()->json(['result' => (int) $total_purchases_weight_day / 1000]);
    }

    public function calculateTotalPurchaseWeightMonth()
    {
        $currentYear = date('Y');
        $currentMonth = date('m');
        $total_purchases_weight_month = 0; // Initialize as 0

        $speculation_id = session()->get('speculation_id', 'tout');

        // Handle multiple years when 'tout' is selected
        if ($speculation_id == 'tout') {
            $activeYears = Year::where('state', 1)->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Fallback: Try to get Cacao campaign
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return response()->json(['result' => 0]);
                }
            }
        } else {
            // Get specific year for the selected speculation
            $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
            if (!$activeYear) {
                return response()->json(['result' => 0]);
            }
            $activeYears = [$activeYear->id];
        }

        // Build placeholders for IN clause
        $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.year_id IN ($yearPlaceholders)
                AND YEAR(purchases.created_at) = ?
                AND MONTH(purchases.created_at) = ?
            ", array_merge($activeYears, [$currentYear, $currentMonth]));
            $total_purchases_weight_month = ($result[0]->TotalWeight ?? 0) / 1000;
        } elseif (auth()->user()->type == 'DELEGATION') {
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                JOIN delegations ON agribusinesses.delegation_id = delegations.id
                WHERE users.type = 'delegue'
                AND purchases.year_id IN ($yearPlaceholders)
                AND YEAR(purchases.created_at) = ?
                AND MONTH(purchases.created_at) = ?
                AND delegations.id = ?
            ", array_merge($activeYears, [$currentYear, $currentMonth, auth()->user()->delegation->id]));
            $total_purchases_weight_month = ($result[0]->TotalWeight ?? 0) / 1000;
        } else {
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                WHERE users.agribusiness_id = ?
                AND users.type = 'delegue'
                AND purchases.year_id IN ($yearPlaceholders)
                AND YEAR(purchases.created_at) = ?
                AND MONTH(purchases.created_at) = ?
            ", array_merge([auth()->user()->agribusiness->id], $activeYears, [$currentYear, $currentMonth]));
        }


        return response()->json(['result' => round($total_purchases_weight_month, 3)]);
    }

    private function achat_attendue()
    {
        $attendue = 0;
        $achat = 0;

        if (session()->get('year_id') === 0) {
            $year = new Year;
        }

        if (is_null(session()->get('year_id'))) {
            $year = Year::where('state', '=', 1)->first();
        }

        if (!is_null(session()->get('year_id'))) {
            $year = $this->year;
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $quotas = DB::select("
                SELECT SUM(quota) as TotalQuota
                FROM quota_farmers
                WHERE year_id = ?
            ", [$year->id]);

            $attendue = $quotas[0]->TotalQuota ?? 0;
        } elseif (auth()->user()->type == "DELEGATION") {
            $quotas = DB::select("
                SELECT SUM(quota_farmers.quota) as TotalQuota
                FROM quota_farmers
                JOIN farmers ON quota_farmers.farmer_id = farmers.id
                JOIN agribusinesses ON farmers.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND quota_farmers.year_id = ?
            ", [auth()->user()->delegation_id, $year->id]);

            $attendue = $quotas[0]->TotalQuota ?? 0;
        } else {
            if (!is_null(auth()->user()->agribusiness)) {
                $quotas = DB::select("
                    SELECT SUM(quota_farmers.quota) as TotalQuota
                    FROM quota_farmers
                    JOIN farmers ON quota_farmers.farmer_id = farmers.id
                    WHERE farmers.agribusiness_id = ?
                    AND quota_farmers.year_id = ?
                ", [auth()->user()->agribusiness->id, $year->id]);

                $attendue = $quotas[0]->TotalQuota ?? 0;
            }
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $purchases = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.year_id = ?
            ", [$year->id]);

            $achat = $purchases[0]->TotalWeight ?? 0;
        } elseif (auth()->user()->type == "DELEGATION") {
            $purchases = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND purchases.year_id = ?
            ", [auth()->user()->delegation_id, $year->id]);

            $achat = $purchases[0]->TotalWeight ?? 0;
        } else {
            if (!is_null(auth()->user()->agribusiness)) {
                $purchases = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND purchases.year_id = ?
                ", [auth()->user()->agribusiness->id, $year->id]);

                $achat = $purchases[0]->TotalWeight ?? 0;
            }
        }

        $achat_attendue = $attendue == 0 ? 0 : ($achat / $attendue) * 100;
        return response()->json(['result' => $achat_attendue]);
    }

    public function calculateAchatAttendue()
    {
        $attendue = 0;
        $achat = 0;
        $speculation_id = session()->get('speculation_id', 'tout');

        // Handle multiple years when 'tout' is selected
        if ($speculation_id == 'tout') {
            $activeYears = Year::where('state', 1)->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Fallback: Try to get Cacao campaign
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return response()->json(['result' => 0]);
                }
            }
        } else {
            // Get specific year for the selected speculation
            $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
            if (!$activeYear) {
                return response()->json(['result' => 0]);
            }
            $activeYears = [$activeYear->id];
        }

        // Build placeholders for IN clause
        $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            // Calculate expected quota
            $quotas = DB::select("
                SELECT SUM(quota) as TotalQuota
                FROM quota_farmers
                WHERE year_id IN ($yearPlaceholders)
            ", $activeYears);

            $attendue = $quotas[0]->TotalQuota ?? 0;

            // Calculate actual purchases
            $purchases = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.year_id IN ($yearPlaceholders)
            ", $activeYears);

            $achat = $purchases[0]->TotalWeight ?? 0;
        } elseif (auth()->user()->type == "DELEGATION") {
            // Calculate expected quota
            $quotas = DB::select("
                SELECT SUM(quota_farmers.quota) as TotalQuota
                FROM quota_farmers
                JOIN farmers ON quota_farmers.farmer_id = farmers.id
                JOIN agribusinesses ON farmers.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND quota_farmers.year_id IN ($yearPlaceholders)
            ", array_merge([auth()->user()->delegation_id], $activeYears));

            $attendue = $quotas[0]->TotalQuota ?? 0;

            // Calculate actual purchases
            $purchases = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND purchases.year_id IN ($yearPlaceholders)
            ", array_merge([auth()->user()->delegation_id], $activeYears));

            $achat = $purchases[0]->TotalWeight ?? 0;
        } else {
            if (!is_null(auth()->user()->agribusiness)) {
                // Calculate expected quota
                $quotas = DB::select("
                    SELECT SUM(quota_farmers.quota) as TotalQuota
                    FROM quota_farmers
                    JOIN farmers ON quota_farmers.farmer_id = farmers.id
                    WHERE farmers.agribusiness_id = ?
                    AND quota_farmers.year_id IN ($yearPlaceholders)
                ", array_merge([auth()->user()->agribusiness->id], $activeYears));

                $attendue = $quotas[0]->TotalQuota ?? 0;

                // Calculate actual purchases
                $purchases = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND purchases.year_id IN ($yearPlaceholders)
                ", array_merge([auth()->user()->agribusiness->id], $activeYears));

                $achat = $purchases[0]->TotalWeight ?? 0;
            }
        }

        $achat_attendue = $attendue == 0 ? 0 : ($achat / $attendue) * 100;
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
        $user = auth()->user();

        $scope = Agribusiness::query();
        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            // toutes les coopératives : aucun filtre
        } elseif ($user->type === 'DELEGATION') {
            $scope->where('delegation_id', $user->delegation_id);
        } elseif (!is_null($user->agribusiness)) {
            $scope->where('id', $user->agribusiness->id);
        } else {
            return response()->json(['created' => 0, 'active' => 0]);
        }

        // Nombre total de coopératives (chaque coopérative comptée une seule fois).
        $created = (clone $scope)->count();

        // Campagnes en cours (state = 1) de la spéculation sélectionnée ;
        // « tout » → toutes les campagnes en cours.
        $speculationId = session()->get('speculation_id');
        if (is_null($speculationId)) {
            $speculationId = Speculation::first()->id;
        }

        $currentYearIds = Year::where('state', 1)
            ->when($speculationId !== 'tout', function ($q) use ($speculationId) {
                $q->where('speculation_id', $speculationId);
            })
            ->pluck('id')
            ->toArray();

        // Coopérative active = au moins un achat (via ses utilisateurs) sur ces
        // campagnes ; comptée une seule fois grâce au whereExists.
        $active = 0;
        if (!empty($currentYearIds)) {
            $active = (clone $scope)
                ->whereExists(function ($q) use ($currentYearIds) {
                    $q->select(DB::raw(1))
                        ->from('users')
                        ->join('purchases', 'purchases.user_id', '=', 'users.id')
                        ->whereColumn('users.agribusiness_id', 'agribusinesses.id')
                        ->whereIn('purchases.year_id', $currentYearIds);
                })
                ->count();
        }

        return response()->json([
            'created' => $created,
            'active'  => $active,
        ]);
    }

    public function calculateTotalPurchaseWeightAgribusiness($without_year = null)
    {
        $total_purchases_weight = 0;
        $speculation_id = session()->get('speculation_id', 'tout');

        // Handle multiple years when 'tout' is selected
        if ($speculation_id == 'tout' && !$without_year) {
            $activeYears = Year::where('state', 1)->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Fallback: Try to get Cacao campaign
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return response()->json(['result' => 0]);
                }
            }
        } else if (!$without_year) {
            // Get specific year for the selected speculation
            $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
            if (!$activeYear) {
                return response()->json(['result' => 0]);
            }
            $activeYears = [$activeYear->id];
        } else {
            $activeYears = []; // Using without_year parameter
        }

        if (auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            if ($without_year) {
                $yearCondition = '';
                $params = [];
            } else {
                $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
                $yearCondition = "AND purchases.year_id IN ($yearPlaceholders)";
                $params = $activeYears;
            }

            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE 1 = 1
                $yearCondition
            ", $params);

            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } elseif (auth()->user()->type == 'DELEGATION') {
            if ($without_year) {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    WHERE agribusinesses.delegation_id = ?
                    AND users.type = 'delegue'
                ", [auth()->user()->delegation->id]);
            } else {
                $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    WHERE agribusinesses.delegation_id = ?
                    AND users.type = 'delegue'
                    AND purchases.year_id IN ($yearPlaceholders)
                ", array_merge([auth()->user()->delegation->id], $activeYears));
            }

            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } else {
            if ($without_year) {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                ", [auth()->user()->agribusiness->id]);
            } else {
                $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    AND purchases.year_id IN ($yearPlaceholders)
                ", array_merge([auth()->user()->agribusiness->id], $activeYears));
            }

            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        }

        $total_purchases_weight = number_format($total_purchases_weight / 1000, 3);

        return response()->json(['result' => $total_purchases_weight]);
    }

    public function total_stock_loading()
    {
        /*
        $agribusinessId = auth()->user()->agribusiness_id;

        // Query to get the total weight of chargement items
        $result = DB::select("
            SELECT SUM(chargement_items.weight) as TotalWeight
            FROM chargement_items
            JOIN chargements ON chargement_items.chargement_id = chargements.id
            JOIN users ON chargements.user_id = users.id
            WHERE chargements.speculation_id = ?
            AND users.agribusiness_id = ?
        ", [$this->year->speculation_id, $agribusinessId]);

        // Get the total weight from the result
        $totalWeight = $result[0]->TotalWeight ?? 0;

        // Round up the total weight and return it
        return ceil($totalWeight);
        */
        $user = auth()->user();
        // Check for specific agribusiness view (for both CONSEIL and DELEGATION users)
        if (!is_null(session()->get('agribusiness_id'))) {
            $agribusinessId = session()->get('agribusiness_id');
        } else {
            $agribusinessId = $user->agribusiness_id;
        }


        // Récupération de speculation_id de la session
        $speculation_id = session()->get('speculation_id', 'tout');

        // Construction de la condition pour le filtrage par speculation_id
        $speculationCondition = '';
        $params = [$agribusinessId];

        if ($speculation_id !== 'tout') {
            $speculationCondition = 'AND chargements.speculation_id = ?';
            $params[] = $speculation_id;
        }

        // Query to get the total weight of chargement items
        $result = DB::select("
            SELECT SUM(chargement_items.weight) as TotalWeight
            FROM chargement_items
            JOIN chargements ON chargement_items.chargement_id = chargements.id
            JOIN users ON chargements.user_id = users.id
            WHERE users.agribusiness_id = ?
            $speculationCondition
        ", $params);

        // Get the total weight from the result
        $totalWeight = $result[0]->TotalWeight ?? 0;
        Log::info("total weight: " . $totalWeight);
        // Round up the total weight and return it
        return $totalWeight;
    }

    public function calculateActualStock()
    {

        $speculation_id = session()->get('speculation_id', 'tout');

        $user_type = auth()->user()->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = auth()->user()->agribusiness->id;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        // Build speculation condition
        $speculationCondition = '';
        $params = [$agribusiness_id];

        if ($speculation_id !== 'tout') {
            $speculationCondition = 'AND years.speculation_id = ?';
            $params[] = $speculation_id;
        }

        // Get total purchases weight
        $result = DB::select("
            SELECT SUM(purchase_items.weight) as TotalWeight
            FROM purchase_items
            JOIN purchases ON purchase_items.purchase_id = purchases.id
            JOIN users ON purchases.user_id = users.id
            JOIN years ON years.id = purchases.year_id
            WHERE users.agribusiness_id = ?
            AND users.type = 'delegue'
            $speculationCondition
        ", $params);

        $total_purchases_weight = $result[0]->TotalWeight ?? 0;

        // Calculate actual stock (total purchases - total chargements)
        $actual_stock = ($total_purchases_weight - $this->total_stock_loading()) / 1000;

        // If negative, return 0 instead
        $actual_stock = max(0, $actual_stock);

        return response()->json([
            'result' => number_format($actual_stock, 3)
        ]);
    }

    /**
     * Calcule la somme totale des poids des chargements pour la campagne en cours
     */
    public function calculateTotalStockLoaded()
    {
        // Récupérer la campagne en cours (année avec state = 1)
        $currentYear = (new GetSelectedYear())->run();

        if (!$currentYear) {
            return response()->json(['result' => '0.000']);
        }

        // Récupération de speculation_id de la session
        $speculation_id = session()->get('speculation_id', 'tout');

        // Déterminer l'agribusiness_id selon le type d'utilisateur
        $user_type = auth()->user()->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = auth()->user()->agribusiness->id ?? null;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        // Si pas d'agribusiness, retourner 0
        if (!$agribusiness_id) {
            return response()->json(['result' => '0.000']);
        }

        // Construction de la condition pour le filtrage par speculation_id
        $speculationCondition = '';
        $params = [$agribusiness_id];

        if ($speculation_id !== 'tout') {
            $speculationCondition = 'AND y.speculation_id = ?';
            $params[] = $speculation_id;
        }

        // Calculer la somme totale des poids des chargement_items pour cette coopérative
        $result = DB::select("
            SELECT SUM(ci.weight) as TotalWeight
            FROM chargement_items ci
            JOIN chargements c ON ci.chargement_id = c.id
            JOIN users u ON c.user_id = u.id
            JOIN years y ON c.year_id = y.id
            WHERE y.state = 1
            AND u.agribusiness_id = ?
            $speculationCondition
        ", $params);

        $totalWeight = $result[0]->TotalWeight ?? 0;

        // Convertir en tonnes et arrondir à 3 décimales
        $totalWeightInTons = round($totalWeight / 1000, 3);

        return response()->json(['result' => $totalWeightInTons]);
    }

    /**
     * Calcule le nombre total de chargements pour la campagne en cours
     */
    public function calculateNumberOfChargements()
    {
        // Récupérer la campagne en cours (année avec state = 1)
        $currentYear = (new GetSelectedYear())->run();

        if (!$currentYear) {
            return response()->json(['result' => '0']);
        }

        // Récupération de speculation_id de la session
        $speculation_id = session()->get('speculation_id', 'tout');

        // Déterminer l'agribusiness_id selon le type d'utilisateur
        $user_type = auth()->user()->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = auth()->user()->agribusiness->id ?? null;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        // Si pas d'agribusiness, retourner 0
        if (!$agribusiness_id) {
            return response()->json(['result' => '0']);
        }

        // Construction de la condition pour le filtrage par speculation_id
        $speculationCondition = '';
        $params = [$agribusiness_id];

        if ($speculation_id !== 'tout') {
            $speculationCondition = 'AND y.speculation_id = ?';
            $params[] = $speculation_id;
        }

        // Calculer le nombre de chargements distincts pour cette coopérative
        $result = DB::select("
            SELECT COUNT(DISTINCT c.id) as TotalChargements
            FROM chargements c
            JOIN users u ON c.user_id = u.id
            JOIN years y ON c.year_id = y.id
            WHERE y.state = 1
            AND u.agribusiness_id = ?
            AND c.status = 'Terminé'
            $speculationCondition
        ", $params);

        $totalChargements = $result[0]->TotalChargements ?? 0;

        return response()->json(['result' => $totalChargements]);
    }

    /**
     * Calcule le volume total des chargements en tonnes pour la campagne en cours
     */
    public function calculateTotalChargementWeight()
    {
        // Récupérer la campagne en cours (année avec state = 1)
        $currentYear = (new GetSelectedYear())->run();

        if (!$currentYear) {
            return response()->json(['result' => '0']);
        }

        // Récupération de speculation_id de la session
        $speculation_id = session()->get('speculation_id', 'tout');

        // Déterminer l'agribusiness_id selon le type d'utilisateur
        $user_type = auth()->user()->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = auth()->user()->agribusiness->id ?? null;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        // Si pas d'agribusiness, retourner 0
        if (!$agribusiness_id) {
            return response()->json(['result' => '0']);
        }

        // Construction de la condition pour le filtrage par speculation_id
        $speculationCondition = '';
        $params = [$agribusiness_id];

        if ($speculation_id !== 'tout') {
            $speculationCondition = 'AND y.speculation_id = ?';
            $params[] = $speculation_id;
        }

        // Calculer le volume total des chargements en grammes pour cette coopérative
        $result = DB::select("
            SELECT SUM(ci.weight) as TotalWeight
            FROM chargement_items ci
            JOIN chargements c ON ci.chargement_id = c.id
            JOIN users u ON c.user_id = u.id
            JOIN years y ON c.year_id = y.id
            WHERE y.state = 1
            AND u.agribusiness_id = ?
            AND c.status = 'Terminé'
            $speculationCondition
        ", $params);

        $totalWeightGrams = $result[0]->TotalWeight ?? 0;
        $totalWeightTons = $totalWeightGrams ? $totalWeightGrams / 1000 : 0;

        return response()->json(['result' => number_format($totalWeightTons, 3, '.', ' ')]);
    }

    /**
     * Calcule le montant total des paiements en attente pour la campagne en cours
     */
    public function calculateTotalPendingPaymentAmount()
    {
        try {
            // Récupération de speculation_id de la session
            $speculation_id = session()->get('speculation_id', 'tout');

            // Déterminer l'agribusiness_id selon le type d'utilisateur
            $user_type = auth()->user()->type;
            if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
                $agribusiness_id = auth()->user()->agribusiness->id ?? null;
            } else {
                $agribusiness_id = session()->get('agribusiness_id');
            }

            if (!$agribusiness_id) {
                return response()->json(['result' => '0']);
            }

            // Construction de la condition pour le filtrage par speculation_id
            $speculationCondition = '';
            $params = [$agribusiness_id];

            if ($speculation_id !== 'tout') {
                $speculationCondition = 'AND y.speculation_id = ?';
                $params[] = $speculation_id;
            }

            // Calculer le montant total des paiements en attente
            $result = DB::select("
                SELECT SUM(ps.amount_push) as TotalPendingAmount
                FROM purchase_sms ps
                JOIN users u ON ps.user_id = u.id
                JOIN years y ON ps.year_id = y.id
                WHERE y.state = 1
                AND u.agribusiness_id = ?
                AND ps.status = 'EN ATTENTE'
                $speculationCondition
            ", $params);

            $totalAmount = $result[0]->TotalPendingAmount ?? 0;

            return response()->json(['result' => number_format($totalAmount, 0, ',', ' ')]);
        } catch (\Exception $e) {
            \Log::error('Erreur calculateTotalPendingPaymentAmount: ' . $e->getMessage());
            return response()->json(['result' => '0']);
        }
    }

    /**
     * Calcule le montant total des dépôts vente non réglés pour la campagne en cours
     */
    public function calculateTotalUnpaidDepotVenteAmount()
    {
        try {
            // Récupération de speculation_id de la session
            $speculation_id = session()->get('speculation_id', 'tout');

            // Déterminer l'agribusiness_id selon le type d'utilisateur
            $user_type = auth()->user()->type;
            if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
                $agribusiness_id = auth()->user()->agribusiness->id ?? null;
            } else {
                $agribusiness_id = session()->get('agribusiness_id');
            }

            if (!$agribusiness_id) {
                return response()->json(['result' => '0']);
            }

            // Construction de la condition pour le filtrage par speculation_id
            $speculationCondition = '';
            $params = [$agribusiness_id];

            if ($speculation_id !== 'tout') {
                $speculationCondition = 'AND y.speculation_id = ?';
                $params[] = $speculation_id;
            }

            // Calculer le montant total des dépôts vente non réglés
            $result = DB::select("
                SELECT SUM(pi.amount) as TotalUnpaidDepotVente
                FROM depotventes dv
                JOIN purchases p ON dv.purchase_id = p.id
                JOIN purchase_items pi ON p.id = pi.purchase_id
                JOIN users u ON p.user_id = u.id
                JOIN years y ON p.year_id = y.id
                WHERE y.state = 1
                AND u.agribusiness_id = ?
                AND (p.status = 'IMPAYE' OR p.status IS NULL OR p.status = '')
                $speculationCondition
            ", $params);

            $totalAmount = $result[0]->TotalUnpaidDepotVente ?? 0;

            return response()->json(['result' => number_format($totalAmount, 0, ',', ' ')]);
        } catch (\Exception $e) {
            \Log::error('Erreur calculateTotalUnpaidDepotVenteAmount: ' . $e->getMessage());
            return response()->json(['result' => '0']);
        }
    }

    public function calculateTotalPaiementFailedWeight()
    {

        $user_type = auth()->user()->type;

        if (!in_array($user_type, ['CONSEIL', 'DELEGATION', 'AUTRES'])) {

            // Check if user has agribusiness
            if (!auth()->user()->agribusiness) {
                return response()->json(['error' => 'Utilisateur non associé à une coopérative.'], 403);
            }

            $speculation_id = session()->get('speculation_id', 'tout');


            if ($speculation_id !== 'tout') {
                $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

                $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = 'delegue'
                ),
                failed_references AS (
                    SELECT reference
                    FROM paiement_failed
                    WHERE user_id IN (SELECT id FROM user_ids)
                ),
                purchases_with_references AS (
                    SELECT id
                    FROM purchases
                    WHERE reference IN (SELECT reference FROM failed_references)
                    AND year_id = ?
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
            ";

                $params = [
                    auth()->user()->agribusiness->id,
                    $this->year_id,
                ];

                $result = DB::select($query, $params);
            } else {
                // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
                $query = "
                    WITH user_ids AS (
                        SELECT id
                        FROM users
                        WHERE agribusiness_id = ? AND type = 'delegue'
                    ),
                    failed_references AS (
                        SELECT reference
                        FROM paiement_failed
                        WHERE user_id IN (SELECT id FROM user_ids)
                    ),
                    active_years AS (
                        SELECT id
                        FROM years
                        WHERE state = 1
                    ),
                    purchases_with_references AS (
                        SELECT p.id
                        FROM purchases p
                        INNER JOIN active_years ay ON p.year_id = ay.id
                        WHERE p.reference IN (SELECT reference FROM failed_references)
                    )
                    SELECT SUM(pi.weight) AS total_weight
                    FROM purchase_items pi
                    JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
                ";

                $params = [
                    auth()->user()->agribusiness->id,
                ];

                $result = DB::select($query, $params);
            }
        } else {

            $speculation_id = session()->get('speculation_id', 'tout');


            if ($speculation_id !== 'tout') {
                //$this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

                $year = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();

                if (!$year) {
                    return response()->json(['error' => 'Aucune campagne active trouvée pour cette spéculation.'], 404);
                }

                $this->year_id = $year->id;

                // Check if user has agribusiness
                if (!auth()->user()->agribusiness) {
                    return response()->json(['error' => 'Utilisateur non associé à une coopérative.'], 403);
                }

                $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = 'delegue'
                ),
                failed_references AS (
                    SELECT reference
                    FROM paiement_failed
                    WHERE user_id IN (SELECT id FROM user_ids)
                ),
                purchases_with_references AS (
                    SELECT id
                    FROM purchases
                    WHERE reference IN (SELECT reference FROM failed_references)
                    AND year_id = ?
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
            ";

                $params = [
                    auth()->user()->agribusiness->id,
                    $this->year_id,
                ];

                $result = DB::select($query, $params);
            } else {
                // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
                $query = "
                    WITH user_ids AS (
                        SELECT id
                        FROM users
                        WHERE type = 'delegue'
                    ),
                    failed_references AS (
                        SELECT reference
                        FROM paiement_failed
                        WHERE user_id IN (SELECT id FROM user_ids)
                    ),
                    active_years AS (
                        SELECT id
                        FROM years
                        WHERE state = 1
                    ),
                    purchases_with_references AS (
                        SELECT p.id
                        FROM purchases p
                        INNER JOIN active_years ay ON p.year_id = ay.id
                        WHERE p.reference IN (SELECT reference FROM failed_references)
                    )
                    SELECT SUM(pi.weight) AS total_weight
                    FROM purchase_items pi
                    JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
                ";

                $params = [];

                $result = DB::select($query, $params);
            }
        }





        // Get the total weight from the result
        $paiementFailedWeight = $result[0]->total_weight ?? 0;

        // Return the result formatted in kilograms
        return response()->json(['result' => number_format($paiementFailedWeight / 1000, 3)]);
    }

    public function paiementFailedTotalAmount()
    {
        /*
        if (auth()->user()->isAdmin()) {
            $amountPaiementFailed = PaiementFailed::query()
                ->where('status','=','IMPAYE')
            ->sum('amount');
        } else {
            $amountPaiementFailed= PaiementFailed::query()
            ->where('status','=','IMPAYE')
            ->whereHas('user', function($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            })
            ->sum('amount');
        }

        //return $amountPaiementFailed;
        return  response()->json(['result' => format_amount($amountPaiementFailed)]);
        */

        $speculation_id = session()->get('speculation_id', 'tout');

        // Base query for PaiementFailed with status 'IMPAYE'
        $query = PaiementFailed::query()
            ->where('status', '=', 'IMPAYE');

        if (!auth()->user()->isAdmin()) {
            // Add condition for non-admin users to filter by agribusiness_id
            $query->whereHas('purchase.user', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            });
        }

        // Add condition to filter by speculation_id through purchase->year relation
        $query->whereHas('purchase.year', function ($query) use ($speculation_id) {
            if ($speculation_id !== 'tout') {
                $query->where('speculation_id', '=', $speculation_id);
            }
        });

        // Calculate the total amount of failed payments
        $amountPaiementFailed = $query->sum('amount');

        return response()->json(['result' => format_amount($amountPaiementFailed)]);
    }


    public function calaulateTotalDepositSaleAmount()
    {
        /*
        if (isset(auth()->user()->agribusiness->id)) {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                WHERE depotventes.agribusiness_id = ?
                AND depotventes.status = 0
            ", [auth()->user()->agribusiness->id]);

            $totalAmountDepotVente = format_amount($result[0]->TotalAmount ?? 0);

        } else {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                WHERE depotventes.status = 0
                AND purchases.year_id = ?
            ", [$this->year_id]);

            $totalAmountDepotVente = format_amount($result[0]->TotalAmount ?? 0);
        }

        return response()->json(['result' => $totalAmountDepotVente]);*/
        $speculation_id = session()->get('speculation_id', 'tout');

        // Check for specific agribusiness view first (session takes priority)
        $agribusiness_id = session()->get('agribusiness_id') ?? auth()->user()->agribusiness->id ?? null;

        if ($agribusiness_id) {
            $params = [$agribusiness_id];
            $speculationCondition = '';

            if ($speculation_id !== 'tout') {
                $speculationCondition = 'AND years.speculation_id = ?';
                $params[] = $speculation_id;
            }

            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.agribusiness_id = ?
                AND depotventes.status = 0
                $speculationCondition
            ", $params);
        } else {
            $params = [$this->year_id];
            $speculationCondition = '';

            if ($speculation_id !== 'tout') {
                $speculationCondition = 'AND years.speculation_id = ?';
                $params[] = $speculation_id;
            }

            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.status = 0
                AND purchases.year_id = ?
                $speculationCondition
            ", $params);
        }

        $totalAmountDepotVente = format_amount($result[0]->TotalAmount ?? 0);

        return response()->json(['result' => $totalAmountDepotVente]);
    }


    public function calculateTotalPurchaseWeightSaleDeposit()
    {
        // dd(session()->get('year_id'));
        /*
         if (isset(auth()->user()->agribusiness->id)) {
             $result = DB::select("
                 SELECT SUM(purchase_items.weight) as TotalWeight
                 FROM purchase_items
                 JOIN purchases ON purchase_items.purchase_id = purchases.id
                 JOIN depotventes ON purchases.id = depotventes.purchase_id
                 WHERE depotventes.agribusiness_id = ?
                 AND depotventes.status = 0
                 AND purchases.year_id = ?
             ", [auth()->user()->agribusiness->id, $this->year_id]);

             $totalStockDepotVente = $result[0]->TotalWeight ?? 0;

         } else {
             $result = DB::select("
                 SELECT SUM(purchase_items.weight) as TotalWeight
                 FROM purchase_items
                 JOIN purchases ON purchase_items.purchase_id = purchases.id
                 JOIN depotventes ON purchases.id = depotventes.purchase_id
                 WHERE depotventes.status = 0
                 AND purchases.year_id = ?
             ", [$this->year_id]);

             $totalStockDepotVente = $result[0]->TotalWeight ?? 0;
         }
             return response()->json(['result' => $totalStockDepotVente / 1000]);

      */
        // Récupérer speculation_id de la session
        $speculation_id = session()->get('speculation_id', 'tout');

        // DEBUG: Log what we're seeing
        Log::info('calculateTotalPurchaseWeightSaleDeposit DEBUG', [
            'user_type' => auth()->user()->type,
            'session_agribusiness_id' => session()->get('agribusiness_id'),
            'user_agribusiness_id' => auth()->user()->agribusiness->id ?? null,
            'speculation_id' => $speculation_id,
            'has_agribusiness_obj' => isset(auth()->user()->agribusiness->id)
        ]);

        //dd($speculation_id);
        try {
            if (isset(auth()->user()->agribusiness->id)) {

                $agribusinessId = auth()->user()->agribusiness->id;

                if ($speculation_id !== 'tout') {
                    $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

                    $sql = "
                        SELECT SUM(purchase_items.weight) as TotalWeight
                        FROM purchase_items
                        JOIN purchases ON purchase_items.purchase_id = purchases.id
                        JOIN depotventes ON purchases.id = depotventes.purchase_id
                        JOIN years ON purchases.year_id = years.id
                        WHERE depotventes.agribusiness_id = ?
                        AND depotventes.status = 0
                        AND years.speculation_id = ?
                        AND year_id = ?
                    ";

                    $params = [$agribusinessId, $speculation_id, $this->year_id];
                } else {
                    // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
                    $sql = "
                        SELECT SUM(purchase_items.weight) as TotalWeight
                        FROM purchase_items
                        JOIN purchases ON purchase_items.purchase_id = purchases.id
                        JOIN depotventes ON purchases.id = depotventes.purchase_id
                        JOIN years ON purchases.year_id = years.id
                        WHERE depotventes.agribusiness_id = ?
                        AND depotventes.status = 0
                        AND years.state = 1
                    ";

                    $params = [$agribusinessId];
                }

                $result = DB::select($sql, $params);
            } elseif (!is_null(session()->get('agribusiness_id'))) {
                // Handle users (CONSEIL or DELEGATION) viewing a specific agribusiness
                Log::info('BRANCH: Viewing specific agribusiness', [
                    'agribusiness_id' => session()->get('agribusiness_id')
                ]);

                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.agribusiness_id = ?
                    AND depotventes.status = 0
                ";

                $params = [session()->get('agribusiness_id')];

                if ($speculation_id !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $speculation_id;
                }

                Log::info('SQL QUERY', ['sql' => $sql, 'params' => $params]);

                $result = DB::select($sql, $params);
            } elseif (auth()->user()->type == 'DELEGATION') {
                Log::info('BRANCH: DELEGATION user viewing delegation dashboard');
                // Handle DELEGATION users viewing delegation aggregate - filter by delegation_id
                if ($speculation_id !== 'tout') {
                    $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
                    if (!$activeYear) {
                        return response()->json(['result' => 0]);
                    }

                    $sql = "
                        SELECT SUM(purchase_items.weight) as TotalWeight
                        FROM purchase_items
                        JOIN purchases ON purchase_items.purchase_id = purchases.id
                        JOIN depotventes ON purchases.id = depotventes.purchase_id
                        JOIN users ON purchases.user_id = users.id
                        JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                        JOIN years ON purchases.year_id = years.id
                        WHERE depotventes.status = 0
                        AND agribusinesses.delegation_id = ?
                        AND years.speculation_id = ?
                        AND years.state = 1
                    ";
                    $params = [auth()->user()->delegation_id, $speculation_id];
                } else {
                    $sql = "
                        SELECT SUM(purchase_items.weight) as TotalWeight
                        FROM purchase_items
                        JOIN purchases ON purchase_items.purchase_id = purchases.id
                        JOIN depotventes ON purchases.id = depotventes.purchase_id
                        JOIN users ON purchases.user_id = users.id
                        JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                        JOIN years ON purchases.year_id = years.id
                        WHERE depotventes.status = 0
                        AND agribusinesses.delegation_id = ?
                        AND years.state = 1
                    ";
                    $params = [auth()->user()->delegation_id];
                }

                $result = DB::select($sql, $params);
            } elseif (auth()->user()->type == "CONSEIL") {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.agribusiness_id = ?
                    AND depotventes.status = 0
                ";

                $params = [session()->get('agribusiness_id')];

                if ($speculation_id !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $speculation_id;
                }

                $result = DB::select($sql, $params);
            } else {
                // For CONSEIL users without agribusiness_id: aggregate all data
                if ($speculation_id !== 'tout') {
                    // Get active year for specific speculation
                    $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
                    if (!$activeYear) {
                        // No active year found for this speculation
                        return response()->json(['result' => 0]);
                    }

                    $sql = "
                        SELECT SUM(purchase_items.weight) as TotalWeight
                        FROM purchase_items
                        JOIN purchases ON purchase_items.purchase_id = purchases.id
                        JOIN depotventes ON purchases.id = depotventes.purchase_id
                        JOIN years ON purchases.year_id = years.id
                        WHERE depotventes.status = 0
                        AND years.speculation_id = ?
                        AND years.state = 1
                    ";
                    $params = [$speculation_id];
                } else {
                    // For 'tout': aggregate across ALL active years
                    $sql = "
                        SELECT SUM(purchase_items.weight) as TotalWeight
                        FROM purchase_items
                        JOIN purchases ON purchase_items.purchase_id = purchases.id
                        JOIN depotventes ON purchases.id = depotventes.purchase_id
                        JOIN years ON purchases.year_id = years.id
                        WHERE depotventes.status = 0
                        AND years.state = 1
                    ";
                    $params = [];
                }

                $result = DB::select($sql, $params);
            }

            // Vérifier que le résultat est bien un nombre
            $totalWeight = $result[0]->TotalWeight ?? 0;
            if (!is_numeric($totalWeight)) {
                throw new \Exception("TotalWeight is not numeric: " . var_export($totalWeight, true));
            }

            $totalWeightDepotVente = round(($totalWeight / 1000), 3);

            return response()->json(['result' => $totalWeightDepotVente]);
        } catch (\Exception $e) {
            // Journalisation de l'erreur
            \Log::error('Error calculating total deposit sale weight', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'An error occurred while calculating the total deposit sale weight'], 500);
        }
    }

    public function calculateTotalPurchaseDelegateCard()
    {
        /*
        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                JOIN users ON purchases.user_id = users.id
                WHERE purchases.year_id = ?
                AND users.agribusiness_id = ?
            ", [$this->year_id, auth()->user()->agribusiness->id]);

            $amountPaidOnCard = $result[0]->TotalAmount ?? 0;

        } else {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                WHERE year_id = ?
            ", [$this->year_id]);

            $amountPaidOnCard = $result[0]->TotalAmount ?? 0;
        }

        return response()->json(['result' => format_amount($amountPaidOnCard)]);
        */
        $user = auth()->user();
        $speculation_id = session()->get('speculation_id', 'tout');

        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {

            $speculation_id = session()->get('speculation_id', 'tout');
            $user = auth()->user();

            $agribusinessId = $user->agribusiness->id;
            $type = 'delegue';

            if ($speculation_id !== 'tout') {
                $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

                $query = "
                    SELECT SUM(p.amount_push) AS TotalAmount
                    FROM purchases p
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND status='PAYE'
                    AND year_id = ?
                ";

                $params = [$agribusinessId, $type, $this->year_id];
            } else {
                // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
                $query = "
                    SELECT SUM(p.amount_push) AS TotalAmount
                    FROM purchases p
                    INNER JOIN years y ON p.year_id = y.id
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND status='PAYE'
                    AND y.state = 1
                ";

                $params = [$agribusinessId, $type];
            }

            $result = DB::select($query, $params);
        } else {
            if ($user->type == "CONSEIL" || !is_null(session()->get('agribusiness_id'))) {
                $params = [$this->year_id, session()->get('agribusiness_id')];
                $speculationCondition = '';

                if ($speculation_id !== 'tout') {
                    $speculationCondition = 'AND years.speculation_id = ?';
                    $params[] = $speculation_id;
                }

                $result = DB::select("
                    SELECT SUM(purchases.amount_push) as TotalAmount
                    FROM purchases
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                    AND users.agribusiness_id = ?
                    AND status = 'PAYE'

                    $speculationCondition
                ", $params);
            } else {
                $params = [$this->year_id];
                $speculationCondition = '';

                if ($speculation_id !== 'tout') {
                    $speculationCondition = 'AND years.speculation_id = ?';
                    $params[] = $speculation_id;
                }

                $result = DB::select("
                    SELECT SUM(purchases.amount_push) as TotalAmount
                    FROM purchases
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                    AND status = 'PAYE'

                    $speculationCondition
                ", $params);
            }
        }

        $amountPaidOnCard = format_amount($result[0]->TotalAmount ?? 0);

        return response()->json(['result' => $amountPaidOnCard]);
    }

    private function total_purchase_delegue()
    {
        $totalPurchaseDelegate = 0;

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.year_id = ?
            ", [$this->year->id]);

            $totalPurchaseDelegate = $result[0]->TotalAmount ?? 0;
        } elseif (auth()->user()->type == 'DELEGATION') {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND purchases.year_id = ?
            ", [auth()->user()->delegation->id, $this->year->id]);

            $totalPurchaseDelegate = $result[0]->TotalAmount ?? 0;
        } else {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                WHERE users.agribusiness_id = ?
                AND purchases.year_id = ?
            ", [auth()->user()->agribusiness->id, $this->year->id]);

            $totalPurchaseDelegate = $result[0]->TotalAmount ?? 0;
        }

        return $totalPurchaseDelegate;
    }

    public function total_purchase_delegue_carte()
    {
        $totalAmountPush = 0;

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                JOIN users ON purchases.user_id = users.id
                WHERE purchases.year_id = ?
                AND users.agribusiness_id = ?
            ", [$this->year_id, auth()->user()->agribusiness->id]);

            $totalAmountPush = $result[0]->TotalAmount ?? 0;
        } else {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                WHERE year_id = ?
            ", [$this->year_id]);

            $totalAmountPush = $result[0]->TotalAmount ?? 0;
        }

        return $totalAmountPush;
    }

    public function calculateAmountPaidInCash()
    {
        /*
        $result = DB::select("
            SELECT SUM(cash_amount) as TotalCashAmount
            FROM purchases
            JOIN users ON purchases.user_id = users.id
            WHERE purchases.year_id = ?
            AND users.agribusiness_id = ?
        ", [$this->year_id, auth()->user()->agribusiness->id]);

        $amountPaidInCash = $result[0]->TotalCashAmount ?? 0;

        return response()->json(['result' => format_amount($amountPaidInCash)]);
        */
        $speculation_id = session()->get('speculation_id', 'tout');
        $user = auth()->user();
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
            $agribusinessId = $user->agribusiness->id;
            $type = 'delegue';

            if ($speculation_id !== 'tout') {
                $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

                $query = "
                    SELECT SUM(p.cash_amount) AS TotalCashAmount
                    FROM purchases p
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND year_id = ?
                ";

                $params = [$agribusinessId, $type, $this->year_id];
            } else {
                // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
                $query = "
                    SELECT SUM(p.cash_amount) AS TotalCashAmount
                    FROM purchases p
                    INNER JOIN years y ON p.year_id = y.id
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND y.state = 1
                ";

                $params = [$agribusinessId, $type];
            }

            $result = DB::select($query, $params);
        } elseif (!is_null(session()->get('agribusiness_id'))) {
            // Handle users (CONSEIL or DELEGATION) viewing a specific agribusiness
            $params = [$this->year_id, session()->get('agribusiness_id')];
            $speculationCondition = '';

            if ($speculation_id !== 'tout') {
                $speculationCondition = 'AND years.speculation_id = ?';
                $params[] = $speculation_id;
            }

            $result = DB::select("
                SELECT SUM(purchases.cash_amount) as TotalCashAmount
                FROM purchases
                JOIN users ON purchases.user_id = users.id
                JOIN years ON purchases.year_id = years.id
                WHERE purchases.year_id = ?
                AND users.agribusiness_id = ?
                $speculationCondition
            ", $params);
        } elseif ($user->type == 'DELEGATION') {
            // Handle DELEGATION users viewing delegation aggregate - filter by delegation_id
            if ($speculation_id !== 'tout') {
                $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
                if (!$activeYear) {
                    return response()->json(['result' => format_amount(0)]);
                }

                $result = DB::select("
                    SELECT SUM(purchases.cash_amount) as TotalCashAmount
                    FROM purchases
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE agribusinesses.delegation_id = ?
                    AND years.speculation_id = ?
                    AND years.state = 1
                ", [auth()->user()->delegation_id, $speculation_id]);
            } else {
                $result = DB::select("
                    SELECT SUM(purchases.cash_amount) as TotalCashAmount
                    FROM purchases
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE agribusinesses.delegation_id = ?
                    AND years.state = 1
                ", [auth()->user()->delegation_id]);
            }
        } else {
            if ($user->type == "CONSEIL") {
                $params = [$this->year_id, session()->get('agribusiness_id')];
                $speculationCondition = '';

                if ($speculation_id !== 'tout') {
                    $speculationCondition = 'AND years.speculation_id = ?';
                    $params[] = $speculation_id;
                }

                $result = DB::select("
                    SELECT SUM(purchases.cash_amount) as TotalCashAmount
                    FROM purchases
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                    AND users.agribusiness_id = ?
                    $speculationCondition
                ", $params);
            } else {
                // For CONSEIL users without agribusiness_id: aggregate all data
                $params = [];
                $speculationCondition = '';

                if ($speculation_id !== 'tout') {
                    // Filter by specific speculation's active year(s)
                    $speculationCondition = 'AND years.speculation_id = ? AND years.state = 1';
                    $params[] = $speculation_id;
                } else {
                    // For 'tout': aggregate across ALL active years
                    $speculationCondition = 'AND years.state = 1';
                }

                $result = DB::select("
                    SELECT SUM(purchases.cash_amount) as TotalCashAmount
                    FROM purchases
                    JOIN years ON purchases.year_id = years.id
                    WHERE 1=1
                    $speculationCondition
                ", $params);
            }
        }

        $amountPaidInCash = format_amount($result[0]->TotalCashAmount ?? 0);

        return response()->json(['result' => $amountPaidInCash]);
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
        $speculation_id = session()->get('speculation_id', 'tout');

        $user_type = auth()->user()->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusinessId = auth()->user()->agribusiness->id;
        } else {
            $agribusinessId = session()->get('agribusiness_id');
        }
        $type = 'delegue';
        $origin = 'OFFLINE';

        if ($speculation_id !== 'tout') {
            $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;

            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = ?
                ),
                purchases_with_user_ids AS (
                    SELECT id
                    FROM purchases
                    WHERE user_id IN (SELECT id FROM user_ids) AND origin = ? AND year_id = ?
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_user_ids pwui ON pi.purchase_id = pwui.id;
            ";

            $params = [$agribusinessId, $type, $origin, $this->year_id];
        } else {
            // SQL Server-safe: Use JOIN with years table instead of IN clause to avoid 2100 parameter limit
            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = ?
                ),
                purchases_with_user_ids AS (
                    SELECT p.id
                    FROM purchases p
                    INNER JOIN years y ON p.year_id = y.id
                    WHERE p.user_id IN (SELECT id FROM user_ids) AND p.origin = ? AND y.state = 1
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_user_ids pwui ON pi.purchase_id = pwui.id;
            ";

            $params = [$agribusinessId, $type, $origin];
        }

        $result = DB::select($query, $params);


        // Get the total weight from the result
        $paiementOfflineWeight = $result[0]->total_weight ?? 0;

        // Return the result formatted in kilograms
        return response()->json(['result' => number_format($paiementOfflineWeight / 1000, 3)]);
    }


    public function countImpactedFarmers()
    {
        // Périmètre de campagnes selon le produit sélectionné (session 'speculation_id').
        // « tout » → toutes les campagnes actives (Cacao + Café) ; sinon la campagne
        // active de la spéculation choisie.
        $speculationId = session()->get('speculation_id');
        if (is_null($speculationId)) {
            $speculationId = Speculation::first()->id;
        }

        $yearIds = Year::where('state', 1)
            ->when($speculationId !== 'tout', function ($q) use ($speculationId) {
                $q->where('speculation_id', $speculationId);
            })
            ->pluck('id')
            ->toArray();

        // Producteurs ayant réalisé au moins un achat sur la/les campagne(s) ciblée(s),
        // restreints aux statuts kyc connus (avec carte : -1, 0, 1 / pré-enregistré : -2).
        $baseQuery = Purchase::whereIn('purchases.year_id', $yearIds)
            ->join('farmers', 'farmers.id', '=', 'purchases.farmer_id');

        if (auth()->user()->type === 'DELEGATION') {
            $baseQuery->whereHas('user', function ($q) {
                $q->whereHas('agribusiness', function ($q) {
                    $q->where('delegation_id', auth()->user()->delegation_id);
                });
            });
        }

        // kyc est stocké en varchar : on compare avec des chaînes pour rester exact et indexable.
        // kyc NULL ou vide est assimilé à kyc 0 → compté dans la catégorie « avec carte ».
        $withCard = (clone $baseQuery)
            ->where(function ($q) {
                $q->whereIn('farmers.kyc', ['-1', '0', '1'])
                    ->orWhereNull('farmers.kyc')
                    ->orWhere('farmers.kyc', '=', '');
            })
            ->distinct('purchases.farmer_id')
            ->count('purchases.farmer_id');

        $preRegistered = (clone $baseQuery)
            ->where('farmers.kyc', '-2')
            ->distinct('purchases.farmer_id')
            ->count('purchases.farmer_id');

        return response()->json([
            'unique_transacted' => $withCard + $preRegistered,
            'with_card'         => $withCard,
            'pre_registered'    => $preRegistered,
        ]);
    }
}
