<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PurchaseItem;
use App\Models\ChargementItem;
use App\Models\Sealed;
use Illuminate\Support\Facades\DB;

class DuplicatePurchaseItemsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $this->authorize('viewDeveloper');

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        return view('developer.duplicate-purchase-items', compact('startDate', 'endDate'));
    }

    public function check(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $startDate = $request->start_date;
        $endDate = $request->end_date;

        // Find duplicate codes in purchase_items
        $query = PurchaseItem::select('code', DB::raw('COUNT(*) as count'))
            ->whereNotNull('code')
            ->where('code', '!=', '')
            ->groupBy('code')
            ->havingRaw('COUNT(*) > 1');

        // Apply date filters if provided
        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        $duplicateCodes = $query->pluck('code')->toArray();

        // Get all purchase items with duplicate codes
        $duplicateItemsQuery = PurchaseItem::with(['purchase.farmer', 'purchase.user'])
            ->whereIn('code', $duplicateCodes);

        // Apply same date filters
        if ($startDate && $endDate) {
            $duplicateItemsQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $duplicateItemsQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $duplicateItemsQuery->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        $duplicateItems = $duplicateItemsQuery->orderBy('code')
            ->orderBy('created_at')
            ->get();

        // Check if codes exist in chargement_items
        $chargementCodesMap = [];
        if (!empty($duplicateCodes)) {
            $sealedCodes = Sealed::whereIn('code', $duplicateCodes)->pluck('id', 'code')->toArray();

            if (!empty($sealedCodes)) {
                $chargementItems = ChargementItem::whereIn('sealed_id', array_values($sealedCodes))
                    ->with('sealed')
                    ->get();

                foreach ($chargementItems as $item) {
                    if ($item->sealed) {
                        $chargementCodesMap[$item->sealed->code] = true;
                    }
                }
            }
        }

        // Group by code
        $groupedDuplicates = [];
        foreach ($duplicateItems as $item) {
            if (!isset($groupedDuplicates[$item->code])) {
                $groupedDuplicates[$item->code] = [
                    'code' => $item->code,
                    'count' => 0,
                    'in_chargement' => isset($chargementCodesMap[$item->code]),
                    'items' => [],
                    'has_same_purchase' => false,
                ];
            }

            $groupedDuplicates[$item->code]['count']++;
            $groupedDuplicates[$item->code]['items'][] = [
                'id' => $item->id,
                'purchase_id' => $item->purchase_id,
                'purchase_reference' => $item->purchase ? $item->purchase->reference : 'N/A',
                'created_at' => is_string($item->created_at) ? $item->created_at : $item->created_at->format('Y-m-d H:i:s'),
                'weight' => $item->weight,
                'price' => $item->price,
                'amount' => number_format($item->amount, 0, ',', ' '),
                'farmer' => $item->purchase && $item->purchase->farmer ? [
                    'id' => $item->purchase->farmer->id,
                    'name' => $item->purchase->farmer->firstname . ' ' . $item->purchase->farmer->lastname,
                    'identifier' => $item->purchase->farmer->identifier,
                ] : null,
                'user' => $item->purchase && $item->purchase->user ? [
                    'id' => $item->purchase->user->id,
                    'name' => $item->purchase->user->firstname . ' ' . $item->purchase->user->lastname,
                    'username' => $item->purchase->user->username,
                ] : null,
            ];
        }

        // Check for same-purchase duplicates
        foreach ($groupedDuplicates as $code => &$group) {
            $purchaseIds = array_map(function($item) {
                return $item['purchase_id'];
            }, $group['items']);

            // If there are fewer unique purchase IDs than total items, there are duplicates within the same purchase
            $uniquePurchaseIds = array_unique($purchaseIds);
            $group['has_same_purchase'] = count($uniquePurchaseIds) < count($purchaseIds);
        }
        unset($group); // Break reference

        // Convert to array and sort by count (highest first)
        $groupedDuplicates = array_values($groupedDuplicates);
        usort($groupedDuplicates, function($a, $b) {
            return $b['count'] - $a['count'];
        });

        return response()->json([
            'success' => true,
            'total_duplicate_codes' => count($groupedDuplicates),
            'total_items' => $duplicateItems->count(),
            'duplicates' => $groupedDuplicates,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }
}
