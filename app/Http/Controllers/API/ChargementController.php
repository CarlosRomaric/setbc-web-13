<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\ChargementCreateRequest;
use App\Http\Resources\Sidore\ChargementItemResource;
use App\Http\Resources\Sidore\ChargementResource;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use App\Models\VerifiedPurchase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class ChargementController extends Controller
{

    /**
     * ChargementController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $data = Chargement::with('speculation', 'storages', 'chargementItems.sealed')
                    ->whereHas('storages', function ($query) use ($request) {
                        $query->where('id', '=', $request->storage_id);
                    })
                    ->when($request->get('status'), function ($query, $status) {
                        $query->where('status', '=', $status);
                    })
                    ->paginate($request->get('perPage', 100));

        return response()->json([
            'success' => true,
            'message' => 'Chargement list returned successfully.',
            'data' => $data
        ]);
    }

    /**
     * @param ChargementCreateRequest $request
     * @return JsonResponse
     */
    public function store(ChargementCreateRequest $request)
    {
        try {

            $items = $request->get('items');

            $totalWeight = array_reduce($items, fn ($total, $item) => $total + $item['weight'], 0);
            $chargement = Chargement::find($items[0]['chargement_id']);
            $chargement->update([
                'status' => $request->get('status'),
                'load_quantity' => $totalWeight
            ]);

//            if ($chargement->quantity < $totalWeight) {
//                return response()->json([
//                    'success' => false,
//                    'message' => 'Le poids total du chargement effectué est supérieur au poids initial demandé.',
//                ], 400);
//            }

            $success = 0;

            foreach ($items as $item) {

                $item = (object) $item;

                $code = $item->code;

                $sealed = Sealed::query()
                    ->where('code', '=', $item->code)
                    ->first();

                $verifiedPurchase = VerifiedPurchase::with('items')
                    ->whereHas('items', function (Builder $builder) use ($code) {
                        $builder->where('code', '=', $code);
                    })
                    ->first();

                if (! is_null($verifiedPurchase) && ! empty($verifiedPurchase)) {
                    if ($verifiedPurchase->storage_id == $item->storage_id) {
                        $isCreated = ChargementItem::updateOrCreate([
                            'chargement_id' => $item->chargement_id,
                            'storage_id' => $item->storage_id,
                            'sealed_id' => $sealed->id,
                        ], [
                            'user_id' => $request->user()->id,
                            'weight' => $item->weight,
                        ]);

                        if ($isCreated) {
                            $success++;
                        }
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Les données ont bien été enregistrées.',
                'data' => [
                    'success' => $success,
                    'total' => count($items)
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

	public function sidore(Request $request)
    {
    	if (! $request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	$chargements = Chargement::with('user.agribusiness', 'speculation', 'year', 'chargementItems.sealed.purchaseItem.purchase.farmer')
                                    ->where('status', '=', 'Terminé')
                                    ->when($request->get('start_date') && $request->get('end_date'), function (Builder $query) use ($request) {
                                        $query->whereBetween('created_at', ["{$request->get('start_date')} 00:00:00",  "{$request->get('end_date')} 23:59:59"]);
                                    })
                                    ->paginate($request->get('perPage', 100));

    	$chargements = Chargement::with('user.agribusiness', 'speculation', 'year', 'chargementItems.sealed.purchaseItem.purchase.farmer')
                            ->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
                            })
                            ->paginate($request->get('perPage', 100));
    }

    public function show(Request $request, Chargement $chargement)
    {
        $items = $chargement->chargementItems()->with('sealed.purchaseItem.purchase.farmer')
                            ->paginate($request->get('perPage', 500));

            $chargement_items = [];
            $load_quantity = 0;

            foreach ($chargement->chargementItems as $chargementItem) {

                $farmer = $chargementItem->sealed->purchaseItem->purchase->farmer;
                $purchase = $chargementItem->sealed->purchaseItem->purchase;

                $chargement_items[] = [
                    "code_chargement" => $chargement->reference,
                    'producteur_id' => $farmer->identifier,
                    'code_scelle' => $chargementItem->sealed->code,
                    "poids_sac" => $chargementItem->weight,
                    "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
                    "coordonne_gps_parcelle" => null,
                    "coordonne_gps_achat" => $purchase->latitude.','.$purchase->longitude,
                    // "date_chargement" => date('d/m/Y H:i:s', strtotime($chargementItem->created_at)),
                    "certification_id" => $purchase->certifications,
                ];

                $load_quantity += $chargementItem->weight;
            }

            $datas = [
                "code_chargement" => $chargement->reference,
                "adg" => $chargement->user->firstname.' '.$chargement->user->lastname.'|'.$chargement->user->phone,
                "produit_id" => $chargement->speculation->speculation_name == 'Cacao'?2:1,
                "quantite_souhaitee" => $chargement->quantity,
                "quantite_chargee" => $load_quantity,
                "date_creation_chargement" => date('d/m/Y H:i:s', strtotime($chargement->created_at)),
                "nombre_sacs" => $chargement->chargementItems->count(),
                "fournisseur_id" => $chargement->user->agribusiness->reference,
                "traite_id" => $chargement->year ? $chargement->year->type : '',
                "campagne_id" => $chargement->year ? $chargement->year->year : '',
                // "prix_bord_champs" => $chargement->year ? $chargement->year->price : '',
                // "chargements_items" => $chargement_items,
            ];

            $json_response[] = $datas;
        }

        return response()->json([
            "chargements" => $json_response,
            "pagination" => [
                "total_number_of_elements" => $chargements->total(),
                "per_page" => $chargements->perPage(),
                "current_page" => $chargements->currentPage(),
                "number_of_pages" => $chargements->lastPage(),
            ],
            
        ], 200);
    }


    public function items(Request $request)
    {
        if ( ! $request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	$json_response = [];
        
        if(!is_null($request->code_chargement))
        {
            $chargementsItems = ChargementItem::whereHas('chargements', function($query) use ($request){
                $query->where('reference',$request->code_chargement);
            })->with('chargements')->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
            ->paginate($request->get('perPage', 100));
        }else{
            $chargementsItems = ChargementItem::with('chargements')->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
            ->paginate($request->get('perPage', 100));
        }

        $chargement_items = [];
        
        foreach ($chargementsItems as $chargementItem) {

            $farmer = $chargementItem->sealed->purchaseItem->purchase->farmer;
            $purchase = $chargementItem->sealed->purchaseItem->purchase;
            
            $chargement_items[] = [
                "code_chargement" => isset($chargementItem->chargements) ? $chargementItem->chargements->reference : $request->code_chargement ,
                'reference_setbc' => $chargementItem->sealed->purchaseItem->purchase->reference,
                'producteur_id' => $farmer->identifier,
                'code_scelle' => $chargementItem->sealed->code,
                "poids_sac" => $chargementItem->weight,
                "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
                "coordonne_gps_parcelle" => null,
                "coordonne_gps_achat" => $purchase->latitude.','.$purchase->longitude,
                // "date_chargement" => date('d/m/Y H:i:s', strtotime($chargementItem->created_at)),
                "certification_id" => $purchase->certifications,
            ];

        }


        return response()->json([
            "chargements_items" => $chargement_items,
            "pagination" => [
                "total_number_of_elements" => $chargementsItems->total(),
                "per_page" => $chargementsItems->perPage(),
                "current_page" => $chargementsItems->currentPage(),
                "number_of_pages" => $chargementsItems->lastPage(),
                // "from" => $chargementsItems->firstItem(),
                // "to" => $chargementsItems->lastItem()
            ],


        ], 200);

    }

}
