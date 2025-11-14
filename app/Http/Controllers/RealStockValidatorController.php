<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Chargement;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\DB;

class RealStockValidatorController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.real-stock-validator');
    }

    public function validateStock(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'agribusiness_reference' => 'required|string'
        ]);

        $reference = $request->agribusiness_reference;

        // Find the agribusiness
        $agribusiness = Agribusiness::where('reference', $reference)->first();

        if (!$agribusiness) {
            return response()->json([
                'success' => false,
                'message' => 'Agribusiness not found with reference: ' . $reference
            ], 404);
        }

        try {
            // Get total purchase items weight
            $totalPurchaseWeight = $this->getTotalPurchaseWeight($agribusiness->id);

            // Get total charged items weight
            $totalChargedWeight = $this->getTotalChargedWeight($agribusiness->id);

            // Calculate real stock
            $calculatedRealStock = $totalPurchaseWeight - $totalChargedWeight;

            // Get dashboard real stock (this might be cached or calculated differently)
            // Assuming there's a real_stock field on agribusiness or it's calculated
            $dashboardRealStock = $agribusiness->real_stock ?? 0;

            // Get detailed breakdowns
            $purchaseBreakdown = $this->getPurchaseBreakdown($agribusiness->id);
            $chargementBreakdown = $this->getChargementBreakdown($agribusiness->id);

            return response()->json([
                'success' => true,
                'agribusiness' => [
                    'id' => $agribusiness->id,
                    'name' => $agribusiness->name,
                    'reference' => $agribusiness->reference,
                    'type' => $agribusiness->type,
                    'department' => $agribusiness->department->name ?? null,
                ],
                'total_purchase_weight' => round($totalPurchaseWeight, 2),
                'total_charged_weight' => round($totalChargedWeight, 2),
                'calculated_real_stock' => round($calculatedRealStock, 2),
                'dashboard_real_stock' => round($dashboardRealStock, 2),
                'purchase_breakdown' => $purchaseBreakdown,
                'chargement_breakdown' => $chargementBreakdown,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error validating stock: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get total weight of all purchase items for an agribusiness
     */
    private function getTotalPurchaseWeight($agribusinessId)
    {
        return PurchaseItem::whereHas('purchase.user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })->sum('weight') ?? 0;
    }

    /**
     * Get total weight of all chargement items for an agribusiness
     */
    private function getTotalChargedWeight($agribusinessId)
    {
        // Get all purchase item IDs for this agribusiness
        $purchaseItemIds = PurchaseItem::whereHas('purchase.user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })->pluck('id');

        // SQL Server has a limit of 2100 parameters, so we need to chunk the IDs
        $totalWeight = 0;
        $chunks = $purchaseItemIds->chunk(2000);

        foreach ($chunks as $chunk) {
            $totalWeight += ChargementItem::whereIn('purchase_item_id', $chunk->toArray())
                ->sum('weight') ?? 0;
        }

        return $totalWeight;
    }

    /**
     * Get detailed breakdown of purchases
     */
    private function getPurchaseBreakdown($agribusinessId)
    {
        $purchases = Purchase::whereHas('user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })
            ->with('purchaseItems')
            ->orderBy('created_at', 'desc')
            ->get();

        return $purchases->map(function ($purchase) {
            $totalWeight = $purchase->purchaseItems->sum('weight');
            $itemsCount = $purchase->purchaseItems->count();

            return [
                'id' => $purchase->id,
                'reference' => $purchase->reference,
                'date' => $purchase->created_at->format('Y-m-d H:i'),
                'items_count' => $itemsCount,
                'total_weight' => round($totalWeight, 2),
            ];
        })->filter(function ($purchase) {
            // Only include purchases with items
            return $purchase['items_count'] > 0;
        })->values();
    }

    /**
     * Get detailed breakdown of chargements
     */
    private function getChargementBreakdown($agribusinessId)
    {
        // Get all purchase IDs for this agribusiness
        $purchaseIds = Purchase::whereHas('user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })->pluck('id');

        // SQL Server has a limit of 2100 parameters
        // If we have too many IDs, we need to use a different approach
        if ($purchaseIds->count() > 2000) {
            // Use a join approach instead of whereIn
            $chargements = Chargement::whereHas('chargementItems.purchaseItem.purchase.user', function ($query) use ($agribusinessId) {
                $query->where('agribusiness_id', $agribusinessId);
            })
            ->with(['chargementItems' => function ($query) use ($agribusinessId) {
                $query->whereHas('purchaseItem.purchase.user', function ($q) use ($agribusinessId) {
                    $q->where('agribusiness_id', $agribusinessId);
                });
            }])
            ->orderBy('created_at', 'desc')
            ->get();
        } else {
            // Get chargements that have items from these purchases
            $chargements = Chargement::whereHas('chargementItems.purchaseItem', function ($query) use ($purchaseIds) {
                $query->whereIn('purchase_id', $purchaseIds);
            })
            ->with(['chargementItems' => function ($query) use ($purchaseIds) {
                $query->whereHas('purchaseItem', function ($q) use ($purchaseIds) {
                    $q->whereIn('purchase_id', $purchaseIds);
                });
            }])
            ->orderBy('created_at', 'desc')
            ->get();
        }

        return $chargements->map(function ($chargement) {
            $totalWeight = $chargement->chargementItems->sum('weight');
            $itemsCount = $chargement->chargementItems->count();

            return [
                'id' => $chargement->id,
                'reference' => $chargement->reference,
                'date' => $chargement->created_at->format('Y-m-d H:i'),
                'items_count' => $itemsCount,
                'total_weight' => round($totalWeight, 2),
            ];
        })->filter(function ($chargement) {
            // Only include chargements with items
            return $chargement['items_count'] > 0;
        })->values();
    }
}
