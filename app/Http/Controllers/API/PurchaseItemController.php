<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\VerifiedPurchase;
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

    /**
     * @param Request $request
     * @param $code
     * @param $storage
     * @return JsonResponse
     */
    public function status(Request $request, $code, $storage)
    {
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

        return response()->json([
            'success' => true,
            'message' => 'Purchase detail successfully returned.',
            'data' => $verifiedPurchase
        ], 200);
    }

}
