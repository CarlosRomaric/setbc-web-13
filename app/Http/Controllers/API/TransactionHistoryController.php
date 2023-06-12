<?php


namespace App\Http\Controllers\API;


use App\Http\Controllers\Controller;
use App\Http\Resources\Sidore\PurchaseResource;
use App\Http\Resources\Sidore\TransactionResource;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TransactionHistoryController extends Controller
{

    /**
     * TransactionHistoryController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function sidore(Request $request)
    {
        if ( ! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $verifiedPurchaseItems = VerifiedPurchaseItem::with(
            'verifiedPurchase.storage', 'verifiedPurchase.purchase.year.speculation',
                    'verifiedPurchase.purchase.farmer', 'verifiedPurchase.purchase.user.agribusiness'
                )
                ->when($request->get('start_date') && $request->get('end_date'), function (Builder $query) use ($request) {
                    $query->whereBetween('created_at', ["{$request->get('start_date')} 00:00:00",  "{$request->get('end_date')} 23:59:59"]);
                })
                ->paginate($request->get('perPage', 100));

        return PurchaseResource::collection($verifiedPurchaseItems);
    }

    public function transactions(Request $request)
    {
        if (! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $purchases = Purchase::with('purchaseItems', 'verifiedPurchase.storage', 'year.speculation', 'farmer', 'user.agribusiness')
            ->has('verifiedPurchase')
            ->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
            ->paginate($request->get('perPage', 100));
            
        $json_response = [];

        foreach ($purchases as $data) {

            $data->verifiedPurchase = $data->verifiedPurchase->first();

            if ($data->verifiedPurchase) {

                $purchase_items = [];

                foreach ($data->purchaseItems as $purchaseItem) {

                    $purchase_items[] = [
                        // "reference_setbc" => $data->reference,
                        "code_scelle" => $purchaseItem->code,
                        "poids" => $purchaseItem->weight,
                        "valeur" => $purchaseItem->amount,
                        "code_magasin" => $data->verifiedPurchase->storage->id,
                        "date_reception" => date('d/m/Y H:i:s', strtotime($purchaseItem->created_at)),
                        //"date_reception" => date('d-m-Y H:i:s', strtotime($data->verifiedPurchase->purchase->created_at)),
                        "statut_sac" => "livré"
                    ];
                }

                $amount = $data->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);

                $weight = $data->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0);

                $datas = [
                    "reference_achat" => $data->reference,
                    "producteur_id" => $data->farmer->identifier,
                    "fournisseur_id" => $data->user->agribusiness->reference,
                    "collecteur_id" => $data->user->reference,
                    "produit_id" => $data->year->speculation->speculation_name == "Cacao" ? 2:1,
                    "campagne_id" => $data->year->id,
                    "traite_id" => $data->year->type,
                    "volume" => $weight,
                    "nombre_sacs" => $data->purchaseItems->count(),
                    "certification_id" => $data->certifications,
                    "latitude"=>$data->latitude,
                    "longitude"=>$data->longitude,
                    "prix_bord_champs" => $data->year->price,
                    "code_parcelle" => null,
                    "montant" => $amount,
                    "type_achat" => $data->origin,
                    "montant_push" => $data->amount_push,
                    "montant_espece" => $amount - $data->amount_push,
                    "statut_paiement" => $data->status == 'PAYE' ? 'PAYER' : 'NON PAYER',
                    "date_paiement" => date('d/m/Y H:i:s', strtotime($data->created_at)),
                    "sacs" => $purchase_items
                ];

                $json_response[] = $datas;
            }
        }


        return response()->json([
            "transactions" => $json_response,
            "pagination" => [
                "total_number_of_elements" => $purchases->total(),
                "per_page" => $purchases->perPage(),
                "current_page" => $purchases->currentPage(),
                "number_of_pages" => $purchases->lastPage(),
                // "from" => $purchases->firstItem(),
                // "to" => $purchases->lastItem()
            ]
        ], 200);
    }

    public function sansSacs(Request $request)
    {
        if (! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $purchases = Purchase::with('purchaseItems', 'verifiedPurchase.storage', 'year.speculation', 'farmer', 'user.agribusiness')
            ->has('verifiedPurchase')
            ->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
            ->paginate($request->get('perPage', 100));
            
        $json_response = [];

        foreach ($purchases as $data) {

            $data->verifiedPurchase = $data->verifiedPurchase->first();

            if ($data->verifiedPurchase) {

                $purchase_items = [];

                foreach ($data->purchaseItems as $purchaseItem) {

                    $purchase_items[] = [
                        // "reference_setbc" => $data->reference,
                        "code_scelle" => $purchaseItem->code,
                        "poids" => $purchaseItem->weight,
                        "valeur" => $purchaseItem->amount,
                        "code_magasin" => $data->verifiedPurchase->storage->id,
                        "date_reception" => date('d/m/Y H:i:s', strtotime($purchaseItem->created_at)),
                        //"date_reception" => date('d-m-Y H:i:s', strtotime($data->verifiedPurchase->purchase->created_at)),
                        "statut_sac" => "livré"
                    ];
                }

                $amount = $data->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);

                $weight = $data->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0);

                $datas = [
                    "reference_achat" => $data->reference,
                    "producteur_id" => $data->farmer->identifier,
                    "fournisseur_id" => $data->user->agribusiness->reference,
                    "collecteur_id" => $data->user->reference,
                    "produit_id" => $data->year->speculation->speculation_name == "Cacao" ? 2:1,
                    "campagne_id" => $data->year->id,
                    "traite_id" => $data->year->type,
                    "volume" => $weight,
                    "nombre_sacs" => $data->purchaseItems->count(),
                    "certification_id" => $data->certifications,
                    "latitude"=>$data->latitude,
                    "longitude"=>$data->longitude,
                    "prix_bord_champs" => $data->year->price,
                    "code_parcelle" => null,
                    "montant" => $amount,
                    "type_achat" => $data->origin,
                    "montant_push" => $data->amount_push,
                    "montant_espece" => $amount - $data->amount_push,
                    "statut_paiement" => $data->status == 'PAYE' ? 'PAYER' : 'NON PAYER',
                    "date_paiement" => date('d/m/Y H:i:s', strtotime($data->created_at)),
                    // "sacs" => $purchase_items
                ];

                $json_response[] = $datas;
            }
        }
        
        return response()->json([
            "transactions" => $json_response,
            "pagination" => [
                "total_number_of_elements" => $purchases->total(),
                "per_page" => $purchases->perPage(),
                "current_page" => $purchases->currentPage(),
                "number_of_pages" => $purchases->lastPage(),
                // "from" => $purchases->firstItem(),
                // "to" => $purchases->lastItem()
            ]
        ], 200);
    }


    public function sacs(Request $request)
    {
        if (! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $purchases = Purchase::where('reference',$request->reference_achat)->with('purchaseItems', 'verifiedPurchase.storage', 'year.speculation', 'farmer', 'user.agribusiness')
            ->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
            ->paginate($request->get('perPage', 100));
            
        $json_response = [];

        foreach ($purchases as $data) {

            $data->verifiedPurchase = $data->verifiedPurchase->first();

            if ($data->verifiedPurchase) {

                $purchase_items = [];

                foreach ($data->purchaseItems as $purchaseItem) {

                    $datas[] = [
                        "reference_setbc" => $data->reference,
                        "code_scelle" => $purchaseItem->code,
                        "poids" => $purchaseItem->weight,
                        "valeur" => $purchaseItem->amount,
                        "code_magasin" => $data->verifiedPurchase->storage->id,
                        "date_reception" => date('d/m/Y H:i:s', strtotime($purchaseItem->created_at)),
                        //"date_reception" => date('d-m-Y H:i:s', strtotime($data->verifiedPurchase->purchase->created_at)),
                        "statut_sac" => "livré"
                    ];
                }

                $amount = $data->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);

                $weight = $data->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0);


                $json_response[] = $datas;
            }
        }

        return response()->json([
            "sacs" => $json_response,
            "pagination" => [
                "total_number_of_elements" => $purchases->total(),
                "per_page" => $purchases->perPage(),
                "current_page" => $purchases->currentPage(),
                "number_of_pages" => $purchases->lastPage(),
                // "from" => $purchases->firstItem(),
                // "to" => $purchases->lastItem()
            ]
        ], 200);
    }

}
