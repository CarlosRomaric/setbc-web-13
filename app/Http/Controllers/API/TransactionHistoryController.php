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

        $verifiedPurchases = VerifiedPurchase::with(
            'items.purchaseItem', 'storage', 'purchase.year.speculation', 'purchase.purchaseItems',
                    'purchase.farmer', 'purchase.user.agribusiness'
            )
            ->when($request->get('start_date') && $request->get('end_date'), function (Builder $query) use ($request) {
                $query->whereBetween('created_at', ["{$request->get('start_date')} 00:00:00",  "{$request->get('end_date')} 23:59:59"]);
            })
            ->paginate($request->get('perPage', 100));

        return TransactionResource::collection($verifiedPurchases);
    }

}
