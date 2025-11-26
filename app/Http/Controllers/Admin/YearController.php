<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\YearStat;
use App\Models\Chargement;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Models\Agribusiness;
use App\Models\PurchaseItem;
use Illuminate\Http\Request;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;

class YearController extends Controller
{
     public $total_purchases_weight;
    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('CAMPAGNE LISTE');

        return view('backend.year.index');
    }

    public function enable(Year $year)
    {
        $this->authorize('ACTIVE CAMPAGNE');

		$year_close = Year::query()
            ->where('state', '=', 1)
            ->where('speculation_id', '=', $year->speculation_id)
            ->first();

        if (isset($year_close->id)) {
            $year_stat = new YearStat;
            $year_stat->year_id = $year_close->id;
            $year_stat->total_weight_purchase = $this->total_purchase_weight();
            $year_stat->total_purchase = $this->total_purchase();
            $year_stat->percent = $this->achat_attendue();
            $year_stat->save();

            $year_close->state = 3;
            $year_close->update();
        }

        $year->state = 1;
        $year->update();

        return back();
    }


    public function show($id)
    {
        $year = Year::find($id);
            view()->share('campagne', $year);
        $data = [
            'year'=>$year,
            
        ];
        return view('backend.year.show', $data);
    }

    public function purchaseIndex($id)
    {
        
        $year = Year::find($id);
        //dd($year);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.purchases.index', $data);   
    }

    public function depotventes($id)
    {
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.depotventes.depotVentesTable', $data);   
    }

    public function chargement($id)
    {
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.chargements.chargementTable', $data);   
    }

    public function rechargement($id)
    {
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.rechargement.rechargementTable', $data);   
    }

    public function rechargement_pos($id)
    {
        
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.rechargement.rechargementPosTable', $data);
    }

    public function operation($id){

        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];

        return view('backend.year.delegue.operation', $data);
    }

    public  function paiement_failed($id)
    {
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];

        return view('backend.year.paiement_failed.paimentFailedTable ', $data);
    }


    public function calculateTotalnumberBags($campagneId, Request $request)
    {
       $year = Year::find($campagneId);
       $speculation_id = $year->speculation_id;

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $total_bags = 
            //Purchase::where('year_id', $year_id)
            Purchase::with('user','year')
                ->whereHas('user', function ($query) {
                    $query->where('agribusiness_id', auth()->user()->agribusiness->id);
                })
                ->whereHas('year', function ($query) use ($speculation_id) {
                    if($speculation_id!='tout')
                    {
                        $speculationId = ($speculation_id === null) ? Speculation::first()->id :$speculation_id;
                        $query->where('speculation_id',$speculationId);
                    }
                    
                })
                ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->select('purchase_items.code')
                ->distinct()
                ->get();
           
            
            $total_chargements = Chargement::with('user','chargementItems', 'year')
                                                ->where('status','Terminé')
                                                ->whereHas('year', function ($query) use($speculation_id) {
                                                    if($speculation_id!='tout'){
                                                        $speculationId = ($speculation_id === null) ? Speculation::first()->id :$speculation_id;
                                                        $query->where('speculation_id', $speculationId);
                                                    }
                                                })
                                                ->whereHas('user', function($query){
                                                    $query->where('agribusiness_id','=',auth()->user()->agribusiness_id);
                                                })->get();

            $total_bags_chargements = $total_chargements->reduce(function($total, $chargement){
                return $total + $chargement->chargementItems->count();
            });
            //$speculation = 
            //dump($total_bags, $total_chargements, $speculation_id, Speculation::first()->speculation_name);
            //dd($total_bags_chargements);

            $result = $total_bags->count() - $total_bags_chargements;
            return response()->json(['result' =>  $result]);
        }
        elseif(auth()->user()->type=="CONSEIL")
        {
            $agribusiness_id = session()->get('agribusiness_id');
            if(!is_null($agribusiness_id))
            {
                $total_bags = 
                //Purchase::where('year_id', $year_id)
                Purchase::with('user','year')
                    ->whereHas('user', function ($query) {
                        $query->where('agribusiness_id', session()->get('agribusiness_id'));
                    })
                    ->whereHas('year', function ($query) use ($speculation_id) {
                        if($speculation_id!='tout')
                        {
                            $speculationId = ($speculation_id === null) ? Speculation::first()->id :$speculation_id;
                            $query->where('speculation_id',$speculationId);
                        }
                        
                    })
                    ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                    ->select('purchase_items.code')
                    ->distinct()
                    ->get();
               
                
                 $total_chargements = Chargement::with('user','chargementItems', 'year')
                                                    ->where('status','Terminé')
                                                    ->whereHas('year', function ($query) use ($speculation_id) {
                                                        if($speculation_id!='tout'){
                                                            $speculationId = ($speculation_id === null) ? Speculation::first()->id :$speculation_id;
                                                            $query->where('speculation_id', $speculationId);
                                                        }
                                                    })
                                                    ->whereHas('user', function($query){
                                                        $query->where('agribusiness_id','=',session()->get('agribusiness_id'));
                                                    })->get();
    
                $total_bags_chargements = $total_chargements->reduce(function($total, $chargement){
                    return $total + $chargement->chargementItems->count();
                });
                //$speculation = 
                //dump($total_bags, $total_chargements, $speculation_id, Speculation::first()->speculation_name);
                //dd($total_bags_chargements);
    
                $result = $total_bags->count() - $total_bags_chargements;
                return response()->json(['result' =>  $result]);

            }else{

                $total_bags = Purchase::where('year_id',$year->id)
                    ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                    ->select('purchase_items.code')
                    ->distinct()
                    ->get();

            }


        }else{
            $total_bags = Purchase::where('year_id', $year->id)
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->select('purchase_items.code')
            ->distinct()
            ->get();

        }

        return response()->json(['result' =>  $total_bags->count()]);
    }

    public function calculateTotalPurchaseWeight($campagneId)
    {
        $year = Year::find($campagneId);
        $speculation_id = $year->speculation_id;
        

            // Initialisation de la variable $total_purchases_weight à 0
            $total_purchases_weight = 0;

            // Construction de la condition pour le filtrage par speculation_id
            $speculationCondition = '';
            $params = [];

            if ($speculation_id !== 'tout') {
                $speculationCondition = "AND years.speculation_id = ? AND years.id = '$year->id'";
                $params[] = $speculation_id;
            }

            // Si l'utilisateur est un administrateur, développeur ou agent Panelys
            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                if(!is_null(session()->get('agribusiness_id')) &&  auth()->user()->type=="CONSEIL")
                {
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
                }else{
                    $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE 1=1
                    $speculationCondition
                    ", $params);
                    $total_purchases_weight = $result[0]->TotalWeight ?? 0;
                }
               

            // Si l'utilisateur a un type 'DELEGATION'
            } elseif(auth()->user()->type == 'DELEGATION') {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN delegations ON agribusinesses.delegation_id = delegations.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE users.type = 'delegue'
                    AND delegations.id ='".auth()->user()->delegation->id."'
                    $speculationCondition
                ", $params);
                $total_purchases_weight = $result[0]->TotalWeight ?? 0;

            // Pour tous les autres types d'utilisateurs
            } else {
                $params = array_merge([auth()->user()->agribusiness->id], $params);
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
            }

            // Stockage du poids total des achats calculé
            $this->total_purchases_weight = $total_purchases_weight;

            // Retourne une réponse JSON contenant le poids total des achats en kilogrammes, formaté avec 3 décimales
            return response()->json(['result' => number_format($total_purchases_weight / 1000, 3)]);
    }

    public function calculateTotalPurchase($campagneId)
    {
        $year = Year::find($campagneId);
        $yearId = $year->id;
        $speculationId = $year->speculation_id;

        $total_purchases = 0;
        $user = auth()->user();

        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            if ($user->type == "CONSEIL" && session()->get('agribusiness_id')) {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('users.agribusiness_id', session()->get('agribusiness_id'))
                    ->where('purchases.year_id', $yearId)
                    ->where('years.speculation_id', $speculationId)
                    ->count();
            } else {
                $total_purchases = DB::table('purchases')
                    ->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('purchases.year_id', $yearId)
                    ->where('years.speculation_id', $speculationId)
                    ->count();
            }
        } elseif ($user->type == 'DELEGATION') {
            $total_purchases = DB::table('purchases')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('delegations.id', $user->delegation->id)
                ->where('purchases.year_id', $yearId)
                ->where('years.speculation_id', $speculationId)
                ->count();
        } else {
            $total_purchases = DB::table('purchases')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', $user->agribusiness->id)
                ->where('purchases.year_id', $yearId)
                ->where('years.speculation_id', $speculationId)
                ->count();
        }

        return response()->json(['result' => $total_purchases]);
    }

    public function calculateTotalPurchaseWeightDay($campagneId)
    {
        $year = Year::find($campagneId);
        $total_purchases_weight_day = 0;
        $today = date('Y-m-d');
        $agribusinessId = auth()->user()->agribusiness_id;

        $query = DB::table('purchases')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('years', 'purchases.year_id', '=', 'years.id') // Join avec years pour filtrer par speculation_id
            ->where('years.speculation_id', $year->speculation_id) // Filtrage par speculation_id
            ->whereDate('purchases.created_at', $today);

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $total_purchases_weight_day = $query->sum('purchase_items.weight');
        } elseif (auth()->user()->type == 'DELEGATION') {
            $total_purchases_weight_day = $query
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->where('agribusinesses.delegation_id', auth()->user()->delegation->id)
                ->sum('purchase_items.weight');
        } else {
            $total_purchases_weight_day = $query
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $agribusinessId)
                ->sum('purchase_items.weight');
        }

        return response()->json(['result' => number_format($total_purchases_weight_day / 1000, 3)]);
    }


    public function calculateTotalPurchaseWeightMonth($campagneId)
    {
        $year = Year::find($campagneId);
        $yearId = $year->id;
        $speculationId = $year->speculation_id;
        $currentYear = date('Y');
        $currentMonth = date('m');
        $total_purchases_weight_month = 0; // Initialize as 0
    
        // Determine the user's agribusiness ID based on role
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $total_purchases_weight_month = PurchaseItem::whereHas('purchase', function ($query) use ($yearId, $currentYear, $currentMonth, $speculationId) {
                    $query->where('year_id', $yearId)
                          ->whereYear('created_at', $currentYear)
                          ->whereMonth('created_at', $currentMonth)
                          ->whereHas('year', function ($query) use ($yearId, $speculationId) {
                              $query->where('id', $yearId)
                                    ->where('speculation_id', $speculationId);
                          });
                })
                ->sum('weight');
    
        } elseif (auth()->user()->type == 'DELEGATION') {
            $total_purchases_weight_month = PurchaseItem::whereHas('purchase', function ($query) use ($yearId, $currentYear, $currentMonth, $speculationId) {
                    $query->where('year_id', $yearId)
                          ->whereYear('created_at', $currentYear)
                          ->whereMonth('created_at', $currentMonth)
                          ->whereHas('year', function ($query) use ($yearId, $speculationId) {
                              $query->where('id', $yearId)
                                    ->where('speculation_id', $speculationId);
                          })
                          ->whereHas('user', function ($query) {
                              $query->where('type', 'delegue')
                                    ->where('agribusiness_id', auth()->user()->agribusiness_id);
                          });
                })
                ->sum('weight');
    
        } else {
            $total_purchases_weight_month = PurchaseItem::whereHas('purchase', function ($query) use ($yearId, $currentYear, $currentMonth, $speculationId) {
                    $query->where('year_id', $yearId)
                          ->whereYear('created_at', $currentYear)
                          ->whereMonth('created_at', $currentMonth)
                          ->whereHas('year', function ($query) use ($yearId, $speculationId) {
                              $query->where('id', $yearId)
                                    ->where('speculation_id', $speculationId);
                          })
                          ->whereHas('user', function ($query) {
                              $query->where('type', 'delegue')
                                    ->where('agribusiness_id', auth()->user()->agribusiness_id);
                          });
                })
                ->sum('weight');
        }
    
        return response()->json(['result' => number_format($total_purchases_weight_month / 1000, 3)]);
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
            $year = $year;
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

    public function calculateTotalPurchaseWeightAgribusiness($campagneId, $without_year = null)
    {
        $year = Year::find($campagneId);
        $speculationId = $year->speculation_id;
        $total_purchases_weight = 0;
        
        if (auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $yearCondition = $without_year ? '' : 'AND purchases.year_id = ?';
            $params = $without_year ? [] : [$year->id];
        
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.speculation_id = ?
                $yearCondition
            ", array_merge([$speculationId], $params));
        
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
            
        } elseif (auth()->user()->type == 'DELEGATION') {
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND users.type = 'delegue'
                AND purchases.year_id = ?
                AND purchases.speculation_id = ?
            ", [auth()->user()->delegation->id, $year->id, $speculationId]);
        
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
                AND purchases.speculation_id = ?
            ", [auth()->user()->agribusiness->id, $year->id, $speculationId]);
        
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        }
        
        $total_purchases_weight = number_format($total_purchases_weight / 1000, 3);
        
        return response()->json(['result' => $total_purchases_weight]);
    }


    public function total_stock_loading($campagneId)
    {
        $year = Year::find($campagneId);
        $speculationId = $year->speculation_id;
        $user = auth()->user();
        
        if ($user->type == "CONSEIL" && !is_null(session()->get('agribusiness_id'))) {
            $agribusinessId = session()->get('agribusiness_id');
        } else {
            $agribusinessId = $user->agribusiness_id;
        }
        
        // Construction de la condition pour le filtrage par speculation_id
        $speculationCondition = '';
        $params = [$agribusinessId, $speculationId];
        
        // Query to get the total weight of chargement items
        $result = DB::select("
            SELECT SUM(chargement_items.weight) as TotalWeight
            FROM chargement_items
            JOIN chargements ON chargement_items.chargement_id = chargements.id
            JOIN users ON chargements.user_id = users.id
            WHERE users.agribusiness_id = ?
            AND chargements.speculation_id = ?
        ", $params);
        
        // Get the total weight from the result
        $totalWeight = $result[0]->TotalWeight ?? 0;
        
        
        $totalWeightInTons = $totalWeight / 1000; // Convertir en tonnes si nécessaire
    
        return $totalWeightInTons;
    }
    

    public function calculateActualStock($campagneId)
    {
        $year = Year::find($campagneId);

        if (!$year) {
            return response()->json([
                'result' => '0.000',
                'previous_campaigns' => '0.000'
            ]);
        }

        $speculationId = $year->speculation_id;
        $campaignStartDate = $year->year_start_at;
        $user = auth()->user();

        if ($user->type == "CONSEIL" && !is_null(session()->get('agribusiness_id'))) {
            $agribusinessId = session()->get('agribusiness_id');
        } else {
            $agribusinessId = $user->agribusiness_id;
        }

        // Single query with conditional SUM based on purchase_items.created_at
        // Purchases created BEFORE campaign start = previous campaigns
        // Purchases created AFTER campaign start = current campaign
        $result = DB::select("
            SELECT
                SUM(CASE WHEN purchase_items.created_at >= ? THEN purchase_items.weight ELSE 0 END) as CurrentWeight,
                SUM(CASE WHEN purchase_items.created_at < ? THEN purchase_items.weight ELSE 0 END) as PreviousWeight
            FROM purchase_items
            JOIN purchases ON purchase_items.purchase_id = purchases.id
            JOIN users ON purchases.user_id = users.id
            JOIN years ON purchases.year_id = years.id
            WHERE users.agribusiness_id = ?
            AND users.type = 'delegue'
            AND years.speculation_id = ?
        ", [$campaignStartDate, $campaignStartDate, $agribusinessId, $speculationId]);

        $current_campaign_weight = $result[0]->CurrentWeight ?? 0;
        $previous_campaigns_weight = $result[0]->PreviousWeight ?? 0;

        // Get total stock loading
        $totalStockLoading = $this->total_stock_loading($campagneId);

        // Calculate actual stock (current campaign purchases - loading, in tons)
        $actualStock = ($current_campaign_weight - ($totalStockLoading * 1000)) / 1000;
        $previous_campaigns_stock = $previous_campaigns_weight / 1000;

        // If negative, return 0 instead
        $actualStock = max(0, $actualStock);

        return response()->json([
            'result' => number_format($actualStock, 3),
            'previous_campaigns' => number_format($previous_campaigns_stock, 3)
        ]);
    }

   
    public function calculateTotalPaiementFailedWeight($campagneId)
    {
        $year = Year::find($campagneId);
      
        $year_id = $year->id; 
        $authUser = auth()->user();

        if( $authUser->type=="COOPERATIVE" || $authUser->type=="COOPERATIVE-SUPERVISEUR" ||  $authUser->type=="ADG")
        {
            $sql = "
                SELECT SUM(pi.weight) as total_weight
                FROM paiement_failed pf
                INNER JOIN purchases p ON pf.reference = p.reference
                INNER JOIN purchase_items pi ON p.id = pi.purchase_id
                INNER JOIN users u ON p.user_id = u.id
                WHERE p.year_id = :year_id
                AND u.agribusiness_id = :agribusiness_id
            ";

            $agribusiness_id = $authUser->agribusiness_id;
            
            $bindings = [
                'year_id' => $year_id,
                'agribusiness_id' => $agribusiness_id
            ];

            // Exécutez la requête SQL brute et récupérez le résultat
            $result = DB::selectOne($sql, $bindings);
            
            // Récupérer la somme totale des poids
            $totalWeight = $result->total_weight;

        }else{
            $sql = "
                SELECT SUM(pi.weight) as total_weight
                FROM paiement_failed pf
                INNER JOIN purchases p ON pf.reference = p.reference
                INNER JOIN purchase_items pi ON p.id = pi.purchase_id
                WHERE p.year_id = :year_id
            ";
            
            $bindings = [
                'year_id' => $year_id,
            ];

            // Exécutez la requête SQL brute et récupérez le résultat
            $result = DB::selectOne($sql, $bindings);
            
            // Récupérer la somme totale des poids
            $totalWeight = $result->total_weight;
        }

        
        // Return the result formatted in kilograms
        return response()->json(['result' => number_format($totalWeight / 1000, 3)]);
    }


    

    public function paiementFailedTotalAmount($campagneId)
    {
        

        $year = Year::find($campagneId);
        $year_id = $year->id;
        $authUser = auth()->user();
        /*
        $query = PaiementFailed::query()
            ->with('purchase')
            ->whereHas('purchase', function($q) use ($year) {
                $q->where('year_id',$year->id);
            });
            
        
        $authUser = auth()->user();

        if ($authUser->type=='COOPERATIVE' || $authUser->type=='COOPERATIVE-SUPERVISEUR' || $authUser->type=='ADG' ) {
            // Add condition for non-admin users to filter by agribusiness_id
            $query->whereHas('purchase.user', function($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            });
        }
        */
            $sql = "
                SELECT SUM(pi.amount) as total_amount
                FROM paiement_failed pf
                INNER JOIN purchases p ON pf.reference = p.reference
                INNER JOIN purchase_items pi ON p.id = pi.purchase_id
                INNER JOIN users u ON p.user_id = u.id
                WHERE p.year_id = :year_id
                AND u.agribusiness_id = :agribusiness_id
            ";

            $agribusiness_id = $authUser->agribusiness_id;
            
            $bindings = [
                'year_id' => $year_id,
                'agribusiness_id' => $agribusiness_id
            ];

            // Exécutez la requête SQL brute et récupérez le résultat
            $amountPaiementFailed = DB::selectOne($sql, $bindings);
    
            return response()->json(['result' => format_amount($amountPaiementFailed->total_amount)]);
    }

   

    public function calculateTotalDepositSaleAmount($campagneId)
    {
        $year = Year::find($campagneId);
        
        $year_id = $year->id;
        $speculation_id = $year->speculation_id;
       

        if (isset(auth()->user()->agribusiness->id)) {
            $params = [auth()->user()->agribusiness->id, $year_id, $speculation_id];

            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.agribusiness_id = ?
                AND depotventes.status = 0
                AND purchases.year_id = ?
                AND years.speculation_id = ?
            ", $params);

        } else {
            $params = [$year_id, $speculation_id];

            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.status = 0
                AND purchases.year_id = ?
                AND years.speculation_id = ?
            ", $params);
        }

        $totalAmountDepotVente = format_amount($result[0]->TotalAmount ?? 0);

        return response()->json(['result' => $totalAmountDepotVente]);
    }

    

    public function calculateTotalPurchaseWeightSaleDeposit($campagneId)
    {
        $year = Year::find($campagneId);
        $yearId = $year->id;
        $speculationId = $year->speculation_id;

        // Récupérer speculation_id de la session
        $sessionSpeculationId = $speculationId;

        try {
            if (isset(auth()->user()->agribusiness->id)) {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.agribusiness_id = ?
                    AND depotventes.status = 0
                    AND purchases.year_id = ?
                ";

                $params = [auth()->user()->agribusiness->id, $yearId];

                if ($sessionSpeculationId !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $sessionSpeculationId;
                }

                $result = DB::select($sql, $params);
            } elseif (!is_null(session()->get('agribusiness_id')) && auth()->user()->type == "CONSEIL") {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.agribusiness_id = ?
                    AND depotventes.status = 0
                    AND purchases.year_id = ?
                ";

                $params = [session()->get('agribusiness_id'), $yearId];

                if ($sessionSpeculationId !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $sessionSpeculationId;
                }

                $result = DB::select($sql, $params);
            } else {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.status = 0
                    AND purchases.year_id = ?
                ";

                $params = [$yearId];

                if ($sessionSpeculationId !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $sessionSpeculationId;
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


    public function calculateTotalPurchaseDelegateCard($campagneId)
    {
        // Récupérer l'année et la spéculation associées à la campagne
        $year = Year::find($campagneId);
        $yearId = $year->id;
        $speculationId = $year->speculation_id;

        // Récupérer speculation_id de la session
        $sessionSpeculationId = session()->get('speculation_id', 'tout');

        $user = auth()->user();

        try {
            if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
                $sql = "
                    SELECT SUM(purchases.amount_push) as TotalAmount
                    FROM purchases
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                    AND users.agribusiness_id = ?
                ";
        
                $params = [$yearId, $user->agribusiness->id];
        
                if ($sessionSpeculationId !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $sessionSpeculationId;
                }
        
                $result = DB::select($sql, $params);
            } elseif ($user->type == "CONSEIL" || !is_null(session()->get('agribusiness_id'))) {
                $sql = "
                    SELECT SUM(purchases.amount_push) as TotalAmount
                    FROM purchases
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                    AND users.agribusiness_id = ?
                ";
        
                $params = [$yearId, session()->get('agribusiness_id')];
        
                if ($sessionSpeculationId !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $sessionSpeculationId;
                }
        
                $result = DB::select($sql, $params);
            } else {
                $sql = "
                    SELECT SUM(purchases.amount_push) as TotalAmount
                    FROM purchases
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                ";
        
                $params = [$yearId];
        
                if ($sessionSpeculationId !== 'tout') {
                    $sql .= " AND years.speculation_id = ?";
                    $params[] = $sessionSpeculationId;
                }
        
                $result = DB::select($sql, $params);
            }

            $amountPaidOnCard = format_amount($result[0]->TotalAmount ?? 0);

            return response()->json(['result' => $amountPaidOnCard]);

        } catch (\Exception $e) {
            // Journalisation de l'erreur
            \Log::error('Error calculating total purchase delegate card amount', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'An error occurred while calculating the total purchase delegate card amount'], 500);
        }
    }


    private function total_purchase_delegue($campagneId)
    {
        $year = Year::find($campagneId);
        $speculationId = $year->speculation_id;

        $totalPurchaseDelegate = 0;

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.year_id = ?
            ", [$year->id]);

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
            ", [auth()->user()->delegation->id, $year->id]);

            $totalPurchaseDelegate = $result[0]->TotalAmount ?? 0;

        } else {
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                WHERE users.agribusiness_id = ?
                AND purchases.year_id = ?
            ", [auth()->user()->agribusiness->id, $year->id]);

            $totalPurchaseDelegate = $result[0]->TotalAmount ?? 0;
        }

        return $totalPurchaseDelegate;
    }


    public function total_purchase_delegue_carte($campagneId)
    {
        $year = Year::find($campagneId);
        $speculationId = $year->speculation_id;

        $totalAmountPush = 0;

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                JOIN users ON purchases.user_id = users.id
                WHERE purchases.year_id = ?
                AND users.agribusiness_id = ?
            ", [$year->id, auth()->user()->agribusiness->id]);

            $totalAmountPush = $result[0]->TotalAmount ?? 0;

        } else {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                WHERE year_id = ?
            ", [$year->id]);

            $totalAmountPush = $result[0]->TotalAmount ?? 0;
        }

        return $totalAmountPush;
    }


    public function calculateAmountPaidInCash($campagneId)
    {
        $year = Year::find($campagneId);
        $speculation_id = $year->speculation_id;
        $user = auth()->user();
    
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
            $params = [$year->id, $user->agribusiness->id];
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
            if ($user->type == "CONSEIL" && !is_null(session()->get('agribusiness_id'))) {
                $params = [$year->id, session()->get('agribusiness_id')];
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
                $params = [$year->id];
                $speculationCondition = '';
    
                if ($speculation_id !== 'tout') {
                    $speculationCondition = 'AND years.speculation_id = ?';
                    $params[] = $speculation_id;
                }
    
                $result = DB::select("
                    SELECT SUM(purchases.cash_amount) as TotalCashAmount
                    FROM purchases
                    JOIN years ON purchases.year_id = years.id
                    WHERE purchases.year_id = ?
                    $speculationCondition
                ", $params);
            }
        }
    
        $amountPaidInCash = format_amount($result[0]->TotalCashAmount ?? 0);
    
        return response()->json(['result' => $amountPaidInCash]);
    }
    

    public function getPurchaseStats(Request $request, $year)
    {
        $agribusiness_id = auth()->user()->agribusiness_id;
        $delegation_id = auth()->user()->delegation_id;

        $amounts = Purchase::statPurchaseAmountByYear($year, $agribusiness_id, $delegation_id);
        $weights = Purchase::statPurchaseWeightByYear($year, $agribusiness_id, $delegation_id);

        return response()->json([
            'amounts' => $amounts,
            'weights' => $weights,
        ]);
    }

    
    public function calculateWeightOfflinePurchases($year_id)
    {

        $user_type=auth()->user()->type;
        if(!in_array($user_type,['DELEGATION','CONSEIL','AUTRES']))
        {
            $speculationCondition = " And year_id = '". $year_id . "'";
        

            $agribusinessId = auth()->user()->agribusiness->id;
            $type = 'delegue';
            $origin = 'OFFLINE';
    
            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = ?
                ),
                purchases_with_user_ids AS (
                    SELECT id
                    FROM purchases
                    WHERE user_id IN (SELECT id FROM user_ids) AND origin = ? $speculationCondition
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_user_ids pwui ON pi.purchase_id = pwui.id;
            ";
    
            $params = [$agribusinessId, $type, $origin];
    
            $result = DB::select($query, $params);
    
    
            // Get the total weight from the result
            $paiementOfflineWeight = $result[0]->total_weight ?? 0;
    
            // Return the result formatted in kilograms
            return response()->json(['result' => number_format($paiementOfflineWeight / 1000, 3)]);
        }else{
            return response()->json(['result'=>0]);
        }


    }
   


}
