<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class PurchaseItemController extends Controller
{

    /**
     *
     * PurchaseItemController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function archive(Request $request)
    {
        $fileName = $request->user()->agribusiness->reference;
        $filePath = storage_path("app/zip-files/purchases/$fileName.zip");

        if (file_exists($filePath)) {
            return response()->download($filePath, $fileName . '.zip', [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment'
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'File not found or is not a zip file.'
        ], 400);
    }

    /**
     * @param Request $request
     * @param $code
     * @param $storage
     * @return JsonResponse
     */
    public function status(Request $request, $code, $storage)
    {
        app(SealedFormatPolicy::class)->assertCodes([(string) $code], $request->user()->agribusiness);

        $data = Purchase::with(['user', 'farmer', 'purchaseItems'])
        ->whereHas('purchaseItems', function (Builder $q) use ($code) {
            $q->where('code', '=', $code);
        })->first();

        if (is_null($data) || empty($data)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce scellé n\'est pas recommandé.',
                'data' => $data
            ], 400);
        }

        $verifiedPurchase = VerifiedPurchase::with('purchase', 'storage', 'user', 'items.purchaseItem')
            ->whereHas('items', function (Builder $builder) use ($code) {
                $builder->where('code', '=', $code);
            })
            ->first();

        if (is_null($verifiedPurchase) || empty($verifiedPurchase)) {
            return response()->json([
                'success' => false,
                'message' => 'Scellé non receptionné.',
            ], 400);
        }

        if ($verifiedPurchase->storage_id !== $storage) {
            return response()->json([
                'success' => false,
                'message' => 'Ce scellé n\'appartient pas aux achats de votre magasin.',
                'data' => $data
            ], 400);
        }

        $purchase = VerifiedPurchaseItem::with('purchaseItem.purchase.year.speculation', 'verifiedPurchase.storage', 'verifiedPurchase.purchase', 'verifiedPurchase.user')
                        ->where('code', '=', $code)
                        ->whereHas('verifiedPurchase', fn ($query) => $query->where('storage_id', '=', $storage))
                        ->first();

        // Récupérer speculation_name via la relation purchase -> year -> speculation
        $speculationName = $purchase->purchaseItem->purchase->year->speculation->speculation_name ?? null;

        // Ajouter speculation_name dans l'objet purchaseItem
        $purchaseItemData = $purchase->purchaseItem->toArray();
        $purchaseItemData['speculation_name'] = $speculationName;

        return response()->json([
            'success' => true,
            'message' => 'Purchase detail successfully returned.',
            'data' => [
                ...$purchase->toArray(),
                'purchaseItem' => $purchaseItemData
            ]
        ], 200);
    }

}
