<?php

namespace App\Http\Controllers\Admin;

use App\Http\Clients\PushClient;
use Log;
use App\Models\Purchase;
use App\Models\Delegation;
use App\Models\Depotvente;
use App\Models\PurchaseSms;
use App\Models\Chargement;
use App\Models\Year;
use App\Models\Agribusiness;
use App\Models\Speculation;
use App\Models\PaiementFailed;
use App\Actions\GetSelectedYear;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;

class AgribusinessController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

    private $agribusiness;
    public $year;
    public $year_id;
    private PushClient $pushClient;

    public function __construct(PushClient $pushClient)
    {
        $this->pushClient = $pushClient;
    }

    /**
     * ============================================================================
     *  LA LISTE DES COOPÉRATIVES — UNE SEULE, POUR TOUT LE MONDE
     * ============================================================================
     *
     * ⚠️ **LA DÉLÉGATION N'EST PLUS POSÉE EN SESSION.** Elle arrive en paramètre
     * (« ?delegation=… »), et le composant en fait un FILTRE de l'écran, que
     * l'utilisateur peut retirer d'un clic.
     *
     * 🐞 Deux défauts disparaissent avec elle :
     *
     *  1. **La délégation restait collée.** Posée en session par un passage
     *     depuis le module des délégations régionales, elle n'était effacée que
     *     pour l'administrateur, le développeur et l'agent Panelys. Un profil
     *     CONSEIL qui avait consulté UNE délégation ne revoyait plus jamais les
     *     autres, sur aucun écran, sans comprendre pourquoi — et sans que rien
     *     ne l'indique.
     *
     *  2. **Le Conseil tombait sur une erreur fatale.** La branche de repli
     *     lisait « $user->delegation->id » pour tout profil non administrateur.
     *     Or le Conseil est un profil NATIONAL : il n'a PAS de délégation
     *     rattachée. C'était donc un « Attempt to read property on null », donc
     *     une page en erreur, sur le menu Coopératives.
     *
     * ⚠️ La session « delegation_id » est désormais EFFACÉE à chaque passage. Ne
     * pas le faire laisserait traîner la valeur posée par les versions
     * précédentes dans les sessions déjà ouvertes : elle continuerait de
     * restreindre la liste après la mise en production, et le filtre de l'écran
     * ne permettrait pas de s'en défaire.
     */
    public function index(?Delegation $delegation = null)
    {
        $this->authorize('COOPERATIVE LISTE');

        session()->forget('delegation_id');

        // La délégation peut venir de l'ancienne route « /{delegation}/delegation »
        // — conservée pour ne pas casser les liens déjà partagés — ou du
        // paramètre de requête que pose le module des délégations régionales.
        /**
         * ⚠️ « $delegation->exists » N'EST PAS UNE PRÉCAUTION SUPERFLUE.
         *
         * Cette méthode sert DEUX routes : « /cooperatives » (sans paramètre) et
         * « /cooperatives/{delegation}/delegation », conservée pour ne pas casser
         * les liens déjà partagés. Sur la première, Laravel ne passe PAS null au
         * paramètre typé : il résout « Delegation » par le conteneur et fabrique
         * une INSTANCE VIDE du modèle.
         *
         * Cet objet est donc truthy, et un simple « $delegation ? … » prenait la
         * mauvaise branche pour lire un identifiant NUL — le paramètre de requête
         * n'était jamais consulté, et la présélection depuis les délégations
         * régionales ne fonctionnait pas. Aucune erreur, juste un filtre absent.
         */
        $delegationId = ($delegation && $delegation->exists)
            ? $delegation->id
            : request()->query('delegation');

        return view('backend.agribusiness.index', [
            'delegation' => ($delegation && $delegation->exists) ? $delegation : null,
            'delegationPreselectionnee' => $delegationId ? (string) $delegationId : null,
        ]);
    }

    public function agribusinesses_sign()
    {
        $this->authorize('DEMANDE COOPERATIVE LISTE');

        return view('backend.agribusiness-sign.index');
    }

    public function show(Agribusiness $agribusiness)
    {
        $this->authorize('COOPERATIVE LISTE');

        $this->agribusiness = $agribusiness;
        $this->year = (new GetSelectedYear)->run();
        $this->year_id = $this->year->id;

        session()->put('agribusiness_id', $agribusiness->id);

        // Default speculation to Cacao when no product has been selected yet,
        // so the stats match what the dropdown visually shows on first load.
        if (!session()->has('speculation_id')) {
            $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
            if ($cacaoSpeculation) {
                session()->put('speculation_id', $cacaoSpeculation->id);
                $cacaoYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                if ($cacaoYear) {
                    session()->put('year_id', $cacaoYear->id);
                    session()->put('year_purchase_id', $cacaoYear->id);
                }
            }
        }

        //dd($this->agribusiness->id, session()->get('agribusiness_id'));
        return view('backend.agribusiness.show', [
            'data' => $this->formatData()
        ]);
    }

    /**
     * Données rendues côté serveur pour la fiche coopérative.
     *
     * ⚠️ La vue backend.agribusiness.show n'affiche que le nom, la campagne et
     * le solde du compte de la coopérative : toutes les cartes chiffrées (poids,
     * sacs, stock, montants…) sont chargées APRÈS l'affichage, en AJAX, par
     * public/js/stats.js (routes /calculate-*), sur la coopérative posée en
     * session plus haut. Leur ancien rendu serveur est commenté dans la vue.
     *
     * 🐞 Ce tableau calculait pourtant encore une quinzaine de totaux en PHP,
     * achat par achat et sac par sac (N+1 sur purchase_items, total_purchase et
     * actual_stock sur TOUTES les campagnes, deux appels Panelys pour le solde),
     * puis les jetait. Le temps de réponse suivait donc la taille de la
     * coopérative : 15 à 43 s pour quelques centaines d'achats, et au-delà de la
     * limite de 60 s (public/index.php) pour COOPRAMA- CA, SC030039, ~2 250
     * achats et ~15 600 sacs sur la campagne. La requête était tuée avant de
     * répondre et la fiche ne s'ouvrait jamais pour le DR.
     *
     * Ne remettre ici une valeur que si la vue l'affiche réellement.
     */
    public function formatData()
    {
        return [
            "agribusiness"=> $this->agribusiness,
            'year'=> $this->year(),
            'year_name'=> $this->year_name(),
            'agribusiness_name'=> $this->agribusiness->name,
            'agribusiness_solde'=>$this->agribusinessSolde(),
        ];
    }



    private function soldeDelegue()
    {
        $users = auth()->user();
    	$token = $users->getToken();
    	if ($token == false) {
        	return 0;
        }

    	$object_solde = $this->getSolde();

    	$solde_delegue = 0;

    	if (!is_null($object_solde) && is_array($object_solde->object)) {

        	foreach ($object_solde->object as $data) {

		        if (!$data->isManager) {
        			$solde_delegue+= $data->balance;
            	}
            }
        }

    	return $solde_delegue;
    }


    private function agribusinessSolde()
    {
        $users = auth()->user();
    	$token = $users->getToken();

    	if ($token == false) {
        	return 'Solde indisponible';
        }

        $object_solde = $this->getSolde();

    	if (!is_null($object_solde) && is_array($object_solde->object)) {
        	foreach ($object_solde->object as $data) {
        		if ($data->isManager) {
            		return format_amount($data->balance);
            	}
        	}
        }

    	return 0;
    }


    public function getSolde(): ?object
    {
        $data = [
            "posId" => (string) $this->agribusiness->pos_id,
            "username" => ""
        ];

        return $this->pushClient->getSoldOfVirtualAccount($data);
    }


	public function paiementFailedTotalAmount()
    {
    	if (auth()->user()->isAdmin()) {
            //get the id of the current agriBusiness

            $sumOfImpayeFailedPayments = $this->agribusiness->users->sum(function ($user) {
                return $user->impayePaiementFaileds->sum('amount');
            });

    		return $sumOfImpayeFailedPayments;

    	} else {
    		return PaiementFailed::query()
	    	->where('status','=','IMPAYE')
    		->whereHas('user', function($query) {
    			$query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
    		})
    		->sum('amount');
    	}
    }

    public function year_name()
    {
        return $this->year->name;
    }

    public function year()
    {
    	return $this->year;

    }

    public function total_purchase()
    {
        return $this->agribusiness->users->reduce(function ($total, $users) {
            return $total + $users->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->year_id == $this->year->id ? 1 : 0);
            }, 0);
        }, 0);
    }

    private function total_purchase_weight($without_year=null)
    {
        return $this->agribusiness->users->reduce(function ($total, $users) {
            return $total + $users->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
        }, 0);

        // $query = function ($query) use ($without_year) {
        //     if (!$without_year) {
        //         $query->where('year_id', $this->year->id);
        //     }
        //     return $query->get();
        // };

        // return $this->agribusiness->users->reduce(function ($total, $users) use ($query) {
        //     return $total + $query($users->purchases())->reduce(function ($total, $purchase) {
        //         return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
        //             return $t + $item->weight;
        //         }, 0));
        //     }, 0);
        // }, 0);
    }

    private function total_purchase_delegue()
    {
        return $this->agribusiness->users->reduce(function ($total, $users) {
            return $total + $users->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);
        }, 0);
    }

	private function total_purchase_sms()
    {

        if(in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS','ADMIN']))
        {
            $sum_of_pending_payments = $this->agribusiness->users->sum(function ($user) {
                return $user->pendingPurchases->sum('amount_push');
            });

    		return $sum_of_pending_payments;

        }else{

            return PurchaseSms::query()
            ->where('status', '=', 'EN ATTENTE')
            ->whereHas('year', function($query) {
                $query->when(!is_null(session()->get('year_id')), function($query) {
                    $query->where('id', '=', session()->get('year_id'));
                   }, function($query) {
                     $query->where('state', '=', 1);
                });
            })
             ->when(!in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS','ADMIN']), function ($query) {
                $query->whereHas('user', function($query) {
                    $query->where('agribusiness_id', '=', $this->agribusiness->id);
                });
           })
           ->sum('amount_push');

        }
    }

	private function no_sync_purchase()
    {

        if(in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS','ADMIN']))
        {
            $sum_of_pending_payments = $this->agribusiness->users->sum(function ($user) {
                return $user->pendingPurchases->sum('quantity');
            });

    		return $sum_of_pending_payments;
        }
        else{


            return PurchaseSms::query()
            ->whereNull('purchase_id')
            ->whereHas('year', function($query) {
                  $query->when(!is_null(session()->get('year_id')), function($query) {
                         $query->where('id', '=', session()->get('year_id'));
                    }, function($query) {
                         $query->where('state', '=', 1);
                  });
           })
           ->when(!in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS']), function ($query) {
                $query->whereHas('user', function($query) {
                   $query->where('agribusiness_id', '=', $this->agribusiness->id);
               });
           })
           ->sum('quantity');


        }
    }

    public function status(Agribusiness $agribusiness)
    {
        $agribusiness->update([
            'status' => !$agribusiness->status
        ]);

        return redirect()->back();
    }

    private function number_bags()
    {

                // $total_bags = Purchase::where('year_id', $this->year->id)
                // ->whereHas('user', function ($query) {
                //     $query->where('agribusiness_id', $this->agribusiness->id);
                // })
                // ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                // ->select('purchase_items.code')
                // ->distinct()
                // ->get();
                // return $total_bags->count();

            // $total_bags = Purchase::where('year_id','=',$this->year->id)
            //                 ->with('user')
            //                 ->whereHas('user', function ($query){
            //                 $query->where('agribusiness_id','=',$this->agribusiness->id);
            //             })->get();
            // return $total_bags->reduce(function($total, $purchase){
            //     return $total + $purchase->purchaseItems->count();
            // });

            $total_bags = Purchase::where('year_id', $this->year_id,)
            ->whereHas('user', function ($query) {
                    $query->where('agribusiness_id', $this->agribusiness->id);
             })
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->select('purchase_items.code')
            ->distinct()
            ->get();

        return $total_bags->count();



    }

    public function total_stock_loading(){
        $agribusinessId = $this->agribusiness->id;
        // $chargemments= Chargement::with('user')
        //                          ->where('year_id','=',$this->year->id)
        //                          ->whereHas('user',function($query) use ($agribusinessId){
        //                             $query->where('agribusiness_id','=',$agribusinessId);
        //                          })
        //                          ->get();

        // return $chargemments->reduce(function($total, $chargement){
        //     return $total + $chargement->load_quantity;
        // });

        $chargemments= Chargement::with('user')
                ->whereHas('user',function($query) use ($agribusinessId){
                $query->where('agribusiness_id','=',$agribusinessId);
                })
                ->get();


        return $chargemments->reduce(function($total, $chargement){
            return $total + $chargement->chargementItems->reduce(function($t,$chargementItem){
                return $t + $chargementItem->weight;
            });
         });



    }

    public function actual_stock(){
        return $this->total_purchase_weight()-$this->total_stock_loading();
    }

    private function total_purchase_weight_sale_deposit(){
        if(isset($this->agribusiness->id)){
            $depotventes = Depotvente::where('agribusiness_id','=',$this->agribusiness->id)
                                        ->with('purchase')
                                        ->whereHas('purchase', function($query){
                                        $query->where('year_id','=',$this->year->id);
                                    })->get();
            return  $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0);
            }, 0);
        }else{
            $depotventes = Depotvente::orderBy('created_at','DESC')
                ->with('purchase')
                ->whereHas('purchase', function($query){
                 $query->where('year_id','=',$this->year->id);
            })->get();

            return $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0);
        }

    }



    public function total_paiement_failed_weight(){

        $paiementFailed = PaiementFailed::all();

        $referencePaiementFailed = [];
        $referencePaiementFailed = array_reduce($paiementFailed->toArray(), function($reference, $item){
            $reference[]= $item['reference'];
            return $reference;
        }, $referencePaiementFailed);

        $purchasesFailed = Purchase::where('year_id','=',$this->year->id)
                            ->with('user')
                            ->whereHas('user', function($query){
                                $query->where('agribusiness_id','=',$this->agribusiness->id);
                            })
                            ->whereIn('reference', $referencePaiementFailed)
                            ->get();

        return $purchasesFailed->reduce(function($total, $purchase){

                 return $total + $purchase->purchaseItems->reduce( function( $t , $purchaseItems){
                        return $t + $purchaseItems->weight;
             });

        });

    }

    private function total_purchase_delegue_carte(){
        //if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){
            //dd(auth()->user()->type);

                $purchaseCarte = Purchase::where('year_id','=',$this->year->id)
                                         ->with('user')
                                         ->whereHas('user', function ($query){
                                            $query->where('agribusiness_id','=',$this->agribusiness->id);
                                        })->get();

                return $purchaseCarte->reduce(function ($total, $purchase){
                    return $total + $purchase->amount_push;
                });


        //}
    }


    private function total_purchase_delegue_espece(){
        return $this->total_purchase_delegue()-$this->total_purchase_delegue_carte();
    }

}
