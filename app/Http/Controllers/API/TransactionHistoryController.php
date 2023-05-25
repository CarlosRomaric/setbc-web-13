<?php


namespace App\Http\Controllers\API;


use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\VerifiedPurchaseItem;
use App\Support\Collection;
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

        $json_response = [];

        $verifiedPurchaseItems = VerifiedPurchaseItem::with('verifiedPurchase.storage', 'verifiedPurchase.purchase.year.speculation', 'verifiedPurchase.purchase.farmer', 'verifiedPurchase.purchase.user.agribusiness')->get();

        foreach ($verifiedPurchaseItems as $data) {

            $datas = [
                "producteur_id" => $data->verifiedPurchase->purchase->farmer->identifier,
                "cooperative_id" => $data->verifiedPurchase->purchase->user->agribusiness->reference,
                "utilisateur_id" => $data->verifiedPurchase->purchase->user->reference,
                "speculation" => $data->verifiedPurchase->purchase->year->speculation->speculation_name,
                "magasin" => $data->verifiedPurchase->storage->name,
                "campagne" => $data->verifiedPurchase->purchase->year->name,
                "reference_achat" => $data->verifiedPurchase->purchase->reference,
                "code_scelle" => $data->code,
                "prix_bord_champs" => $data->verifiedPurchase->purchase->year->price,
                "poids" => $data->purchaseItem->weight,
                "valeur" => $data->purchaseItem->amount,
                "certification" => $data->verifiedPurchase->purchase->certifications,
                "latitude" => $data->verifiedPurchase->purchase->latitude,
                "longitude" => $data->verifiedPurchase->purchase->longitude,
                "date_achat" => date('d/m/Y H:i:s', strtotime($data->verifiedPurchase->purchase->created_at)),
                "date_reception" => date('d/m/Y H:i:s', strtotime($data->created_at)),
                // "departement" => $data->verifiedPurchase->purchase->user->agribusiness->departement,
                // "delegation" => $data->verifiedPurchase->purchase->user->agribusiness->delegation->delegation_name,
            ];

            $json_response[] = $datas;
        }

        if (count($json_response) < 1) {
            return response()->json([]);
        }

        return response()->json(
            (new Collection($json_response))
                ->when($request->get('start_date') && $request->get('end_date'), function ($collection) use ($request) {
                    $collection->whereBetween('date_achat', [$request->get('start_date'), $request->get('end_date')]);
                })
                ->paginate($request->get('perPage', 100)),
            200);
    }

    public function transactionsolder(Request $request)
    {
        if (! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $json_response = [];

        $purchases = Purchase::with('purchaseItems', 'year.speculation', 'farmer', 'user.agribusiness')->get();

        foreach ($purchases as $data) {

            $amount = $data->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->amount;
            }, 0);

            $weight = $data->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->weight;
            }, 0);

            $datas = [
                "producteur_id" => $data->farmer->identifier,
                "cooperative_id" => $data->user->agribusiness->reference,
                "utilisateur_id" => $data->user->reference,
                "reference_achat" => $data->reference,
                "poids" => $weight,
                "nombre_sacs" => $data->purchaseItems->count(),
                "montant" => $amount,
                "statut" => $data->status == 'PAYE' ? 'PAYER' : 'NON PAYER',
                "latitude" => $data->latitude,
                "longitude" => $data->longitude,
                "date_paiement" => date('d/m/Y H:i:s', strtotime($data->created_at)),
            ];

            $json_response[] = $datas;
        }

        if (count($json_response) < 1) {
            return response()->json([]);
        }

        return response()->json(
            (new Collection($json_response))
                ->when($request->get('start_date') && $request->get('end_date'), function ($collection) use ($request) {
                    $collection->whereBetween('date_paiement', [$request->get('start_date'), $request->get('end_date')]);
                })
                ->paginate($request->get('perPage', 100)),
            200);
    }

    public function transactions(Request $request)
    {
        if (! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $purchases = Purchase::with('purchaseItems', 'verifiedPurchase.storage', 'year.speculation', 'farmer', 'user.agribusiness')->get();

        $json_response = [];

        foreach ($purchases as $data) {

            $data->verifiedPurchase = $data->verifiedPurchase->first();

            if ($data->verifiedPurchase) {

                $purchase_items = [];

                foreach ($data->purchaseItems as $purchaseItem) {

                    $purchase_items[] = [
                        "reference_setbc" => $data->reference,
                        "code_scelle" => $purchaseItem->code,
                        "poids" => $purchaseItem->weight,
                        "valeur" => $purchaseItem->amount,
                        "code_magasin" => $data->verifiedPurchase->storage->id,
                        "date_reception" => date('d/m/Y H:i:s', strtotime($purchaseItem->created_at)),
                        //"date_reception" => date('d-m-Y H:i:s', strtotime($data->verifiedPurchase->purchase->created_at)),
                        "status" => "livré"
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
                    "fournisseur" => $data->user->agribusiness->name,
                    "collecteur" => $data->user->reference,
                    "produit" => $data->year->speculation->speculation_name,
                    "code_campagne" => $data->year->id,
                    "code_traite" => $data->year->type,
                    "volume" => $weight,
                    "nombre_sacs" => $data->purchaseItems->count(),
                    "code_certification" => $data->certifications,
                    "latitude"=>$data->latitude,
                    "longitude"=>$data->longitude,
                    "prix_bord_champs" => $data->year->price,
                    "code_parcelle" => null,
                    "montant" => $amount,
                    "type_achat" => $data->origin,
                    "montant_push" => $data->amount_push,
                    "montant_espece" => $amount - $data->amount_push,
                    "statut" => $data->status == 'PAYE' ? 'PAYER' : 'NON PAYER',
                    "date_paiement" => date('d/m/Y H:i:s', strtotime($data->created_at)),
                    "sacs" => $purchase_items
                ];

                $json_response[] = $datas;
            }
        }

        if (count($json_response) < 1) {
            return response()->json([]);
        }

        return response()->json(
            (new Collection($json_response))
                ->when($request->get('start_date') && $request->get('end_date'), function ($collection) use ($request) {
                    $collection->whereBetween('date_paiement', [$request->get('start_date'), $request->get('end_date')]);
                })
                ->paginate($request->get('perPage', 100)),
            200);
    }

}
