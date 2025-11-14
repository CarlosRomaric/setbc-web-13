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
        // Get all sealed codes for purchase items from this agribusiness
        $sealedCodes = PurchaseItem::whereHas('purchase.user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })->pluck('code')->unique()->filter();

        if ($sealedCodes->isEmpty()) {
            return 0;
        }

        // SQL Server has a limit of 2100 parameters, so we need to chunk the codes
        $totalWeight = 0;
        $chunks = $sealedCodes->chunk(2000);

        foreach ($chunks as $chunk) {
            // Get sealed IDs from codes
            $sealedIds = \App\Models\Sealed::whereIn('code', $chunk->toArray())->pluck('id');

            if ($sealedIds->isNotEmpty()) {
                $totalWeight += ChargementItem::whereIn('sealed_id', $sealedIds->toArray())
                    ->sum('weight') ?? 0;
            }
        }

        return $totalWeight;
    }

    /**
     * Get detailed breakdown of purchases
     */
    private function getPurchaseBreakdown($agribusinessId)
    {
        // Get purchase IDs first
        $purchaseIds = Purchase::whereHas('user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })
            ->orderBy('created_at', 'desc')
            ->pluck('id');

        // Process in chunks to avoid SQL Server parameter limit
        $allPurchases = collect([]);
        $chunks = $purchaseIds->chunk(1000);

        foreach ($chunks as $chunk) {
            $purchases = Purchase::whereIn('id', $chunk->toArray())
                ->with('purchaseItems')
                ->orderBy('created_at', 'desc')
                ->get();

            $allPurchases = $allPurchases->merge($purchases);
        }

        return $allPurchases->map(function ($purchase) {
            $totalWeight = $purchase->purchaseItems->sum('weight');
            $itemsCount = $purchase->purchaseItems->count();

            return [
                'id' => $purchase->id,
                'reference' => $purchase->reference,
                'date' => \Carbon\Carbon::parse($purchase->created_at)->format('Y-m-d H:i'),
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
        // Get all sealed codes for purchase items from this agribusiness
        $sealedCodes = PurchaseItem::whereHas('purchase.user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        })->pluck('code')->unique()->filter();

        if ($sealedCodes->isEmpty()) {
            return collect([]);
        }

        // Get sealed IDs from codes (handling SQL Server 2100 parameter limit)
        $sealedIds = collect([]);
        $codeChunks = $sealedCodes->chunk(2000);

        foreach ($codeChunks as $chunk) {
            $ids = \App\Models\Sealed::whereIn('code', $chunk->toArray())->pluck('id');
            $sealedIds = $sealedIds->merge($ids);
        }

        if ($sealedIds->isEmpty()) {
            return collect([]);
        }

        // Get chargements by chunking sealed IDs to avoid SQL Server parameter limit
        $allChargements = collect([]);
        $idChunks = $sealedIds->chunk(1000);

        foreach ($idChunks as $chunk) {
            $chargements = Chargement::whereHas('chargementItems', function ($query) use ($chunk) {
                $query->whereIn('sealed_id', $chunk->toArray());
            })
            ->with(['chargementItems' => function ($query) use ($chunk) {
                $query->whereIn('sealed_id', $chunk->toArray());
            }])
            ->orderBy('created_at', 'desc')
            ->get();

            $allChargements = $allChargements->merge($chargements);
        }

        // Remove duplicates (a chargement might appear in multiple chunks)
        $allChargements = $allChargements->unique('id');

        return $allChargements->map(function ($chargement) {
            $totalWeight = $chargement->chargementItems->sum('weight');
            $itemsCount = $chargement->chargementItems->count();

            return [
                'id' => $chargement->id,
                'reference' => $chargement->reference,
                'date' => \Carbon\Carbon::parse($chargement->created_at)->format('Y-m-d H:i'),
                'items_count' => $itemsCount,
                'total_weight' => round($totalWeight, 2),
            ];
        })->filter(function ($chargement) {
            // Only include chargements with items
            return $chargement['items_count'] > 0;
        })->values();
    }
}
