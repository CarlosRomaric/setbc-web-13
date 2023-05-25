<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\ChargementCreateRequest;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use App\Models\VerifiedPurchase;
use App\Support\Collection;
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

                if (!is_null($verifiedPurchase) && !empty($verifiedPurchase)) {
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
    	if ( ! $request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	$json_response = [];

    	$chargements = Chargement::with('user.agribusiness', 'speculation', 'year', 'chargementItems.sealed.purchaseItem.purchase.farmer')->get();

        foreach ($chargements as $chargement) {

            $chargement_items = [];
            $load_quantity = 0;

            foreach ($chargement->chargementItems as $chargementItem) {

                $farmer = $chargementItem->sealed->purchaseItem->purchase->farmer;
                $purchase = $chargementItem->sealed->purchaseItem->purchase;

                $chargement_items[] = [
                    "code_chargement" => $chargement->reference,
                    'matricule_producteur' => $farmer->firstname.' '.$farmer->lastname,
                    'code_scelle' => $chargementItem->sealed->code,
                    "poids_sac" => $chargementItem->weight,
                    "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
                    "coordonne_gps_parcelle" => null,
                    "coordonne_gps_achat" => $purchase->latitude.','.$purchase->longitude,
                    "date_chargement" => date('d/m/Y H:i:s', strtotime($chargementItem->created_at)),
                    "certification" => $purchase->certifications,
                ];

                $load_quantity += $chargementItem->weight;
            }

            $datas = [
                "code_chargement" => $chargement->reference,
                "adg" => $chargement->user->firstname.' '.$chargement->user->lastname,
                "speculation" => $chargement->speculation->speculation_name,
                "quantite_souhaitee" => $chargement->quantity,
                "quantite_chargee" => $load_quantity,
                "date_creation_chargement" => date('d/m/Y H:i:s', strtotime($chargement->created_at)),
                "nombre_sacs" => $chargement->chargementItems->count(),
                "code_ccc_cooperative" => $chargement->user->agribusiness->reference,
                "type_campagne" => $chargement->year ? $chargement->year->type : '',
                "annee_campagne" => $chargement->year ? $chargement->year->year : '',
                "prix_bord_champs" => $chargement->year ? $chargement->year->price : '',
                "chargements" => $chargement_items,
            ];

            $json_response[] = $datas;
        }

        if (count($json_response) < 1) {
            return response()->json([]);
        }

        return response()->json(
            (new Collection($json_response))
                ->when($request->get('start_date') && $request->get('end_date'), function ($collection) use ($request) {
                    $collection->whereBetween('date_creation_chargement', [$request->get('start_date'), $request->get('end_date')]);
                })
                ->paginate($request->get('perPage', 100)),
        200);
    }

}
