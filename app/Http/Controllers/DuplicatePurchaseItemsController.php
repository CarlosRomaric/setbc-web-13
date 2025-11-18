<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PurchaseItem;
use App\Models\ChargementItem;
use App\Models\Sealed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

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
            'chargement_filter' => 'nullable|in:in_chargement,not_in_chargement',
            'weight_filter' => 'nullable|in:both_above_60kg',
            'same_purchase_filter' => 'nullable|in:same_purchase,different_purchase',
            'cooperative_reference' => 'nullable|string',
        ]);

        $startDate = $request->start_date;
        $endDate = $request->end_date;
        $chargementFilter = $request->chargement_filter;
        $weightFilter = $request->weight_filter;
        $samePurchaseFilter = $request->same_purchase_filter;
        $cooperativeReference = $request->cooperative_reference;

        // Find duplicate codes in purchase_items using JOIN to avoid parameter limit
        $query = DB::table('purchase_items')
            ->select('purchase_items.code', DB::raw('COUNT(*) as count'))
            ->whereNotNull('purchase_items.code')
            ->where('purchase_items.code', '!=', '');

        // Apply cooperative reference filter if provided using JOIN
        if ($cooperativeReference) {
            $query->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->where('agribusinesses.reference', 'like', '%' . $cooperativeReference . '%');
        }

        // Apply date filters if provided
        if ($startDate && $endDate) {
            $query->whereBetween('purchase_items.created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $query->where('purchase_items.created_at', '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $query->where('purchase_items.created_at', '<=', $endDate . ' 23:59:59');
        }

        $query->groupBy('purchase_items.code')
            ->havingRaw('COUNT(*) > 1');

        $duplicateCodes = $query->pluck('code')->toArray();

        if (empty($duplicateCodes)) {
            return response()->json([
                'success' => true,
                'total_duplicate_codes' => 0,
                'total_items' => 0,
                'duplicates' => [],
                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'chargement_filter' => $chargementFilter,
                    'cooperative_reference' => $cooperativeReference,
                ],
            ]);
        }

        // Get all purchase items with duplicate codes using chunking to avoid parameter limit
        $duplicateItems = new Collection();
        $chunkSize = 2000; // SQL Server limit is 2100, use 2000 to be safe

        foreach (array_chunk($duplicateCodes, $chunkSize) as $codeChunk) {
            $itemsQuery = PurchaseItem::query()->whereIn('code', $codeChunk);

            // Apply cooperative reference filter using JOIN instead of whereHas
            if ($cooperativeReference) {
                $itemsQuery->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->where('agribusinesses.reference', 'like', '%' . $cooperativeReference . '%')
                    ->select('purchase_items.*'); // Only select purchase_items columns to avoid conflicts
            }

            // Apply same date filters
            if ($startDate && $endDate) {
                $itemsQuery->whereBetween('purchase_items.created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            } elseif ($startDate) {
                $itemsQuery->where('purchase_items.created_at', '>=', $startDate . ' 00:00:00');
            } elseif ($endDate) {
                $itemsQuery->where('purchase_items.created_at', '<=', $endDate . ' 23:59:59');
            }

            $duplicateItems = $duplicateItems->merge(
                $itemsQuery->orderBy('purchase_items.code')->orderBy('purchase_items.created_at')->get()
            );
        }

        // Load relationships separately in chunks to avoid parameter limit
        // This approach prevents the "2100 parameter" error by:
        // 1. Loading each relationship type separately in chunks of 2000
        // 2. Manually attaching relationships instead of using eager loading
        $purchaseIds = $duplicateItems->pluck('purchase_id')->unique()->values()->toArray();

        // Load purchases in chunks
        $purchases = new Collection();
        foreach (array_chunk($purchaseIds, $chunkSize) as $purchaseChunk) {
            $purchases = $purchases->merge(
                \App\Models\Purchase::whereIn('id', $purchaseChunk)->get()
            );
        }
        $purchaseMap = $purchases->keyBy('id');

        // Load farmers in chunks
        $farmerIds = $purchases->pluck('farmer_id')->unique()->filter()->values()->toArray();
        $farmers = new Collection();
        foreach (array_chunk($farmerIds, $chunkSize) as $farmerChunk) {
            $farmers = $farmers->merge(
                \App\Models\Farmer::whereIn('id', $farmerChunk)->get()
            );
        }
        $farmerMap = $farmers->keyBy('id');

        // Load users in chunks
        $userIds = $purchases->pluck('user_id')->unique()->filter()->values()->toArray();
        $users = new Collection();
        foreach (array_chunk($userIds, $chunkSize) as $userChunk) {
            $users = $users->merge(
                \App\Models\User::whereIn('id', $userChunk)->get()
            );
        }
        $userMap = $users->keyBy('id');

        // Load agribusinesses in chunks
        $agribusinessIds = $users->pluck('agribusiness_id')->unique()->filter()->values()->toArray();
        $agribusinesses = new Collection();
        foreach (array_chunk($agribusinessIds, $chunkSize) as $agribusinessChunk) {
            $agribusinesses = $agribusinesses->merge(
                \App\Models\Agribusiness::whereIn('id', $agribusinessChunk)->get()
            );
        }
        $agribusinessMap = $agribusinesses->keyBy('id');

        // Manually attach relationships
        foreach ($users as $user) {
            if ($user->agribusiness_id) {
                $user->setRelation('agribusiness', $agribusinessMap->get($user->agribusiness_id));
            }
        }

        foreach ($purchases as $purchase) {
            if ($purchase->farmer_id) {
                $purchase->setRelation('farmer', $farmerMap->get($purchase->farmer_id));
            }
            if ($purchase->user_id) {
                $purchase->setRelation('user', $userMap->get($purchase->user_id));
            }
        }

        foreach ($duplicateItems as $item) {
            $item->setRelation('purchase', $purchaseMap->get($item->purchase_id));
        }

        // Check if codes exist in chargement_items using chunking
        $chargementCodesMap = [];

        // First get sealed IDs in chunks
        $sealedCodes = [];
        foreach (array_chunk($duplicateCodes, $chunkSize) as $codeChunk) {
            $sealedChunk = Sealed::whereIn('code', $codeChunk)
                ->select('id', 'code')
                ->get();

            foreach ($sealedChunk as $sealed) {
                $sealedCodes[$sealed->code] = $sealed->id;
            }
        }

        // Then check chargement items in chunks
        if (!empty($sealedCodes)) {
            $sealedIds = array_values($sealedCodes);

            foreach (array_chunk($sealedIds, $chunkSize) as $idChunk) {
                $chargementItems = ChargementItem::whereIn('sealed_id', $idChunk)
                    ->select('sealed_id')
                    ->distinct()
                    ->get();

                foreach ($chargementItems as $item) {
                    // Find the code for this sealed_id
                    $code = array_search($item->sealed_id, $sealedCodes);
                    if ($code !== false) {
                        $chargementCodesMap[$code] = true;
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
                'cooperative' => $item->purchase && $item->purchase->user && $item->purchase->user->agribusiness ? [
                    'id' => $item->purchase->user->agribusiness->id,
                    'name' => $item->purchase->user->agribusiness->name,
                    'reference' => $item->purchase->user->agribusiness->reference,
                ] : null,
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

        // Apply chargement filter if provided
        if ($chargementFilter === 'in_chargement') {
            $groupedDuplicates = array_filter($groupedDuplicates, function($group) {
                return $group['in_chargement'] === true;
            });
            $groupedDuplicates = array_values($groupedDuplicates); // Re-index array
        } elseif ($chargementFilter === 'not_in_chargement') {
            $groupedDuplicates = array_filter($groupedDuplicates, function($group) {
                return $group['in_chargement'] === false;
            });
            $groupedDuplicates = array_values($groupedDuplicates); // Re-index array
        }

        // Apply weight filter if provided
        if ($weightFilter === 'both_above_60kg') {
            $groupedDuplicates = array_filter($groupedDuplicates, function($group) {
                // Check if all items in this group have weight > 60
                $allAbove60 = true;
                foreach ($group['items'] as $item) {
                    if ($item['weight'] <= 60) {
                        $allAbove60 = false;
                        break;
                    }
                }
                return $allAbove60;
            });
            $groupedDuplicates = array_values($groupedDuplicates); // Re-index array
        }

        // Apply same purchase filter if provided
        if ($samePurchaseFilter === 'same_purchase') {
            // Only show groups where items are in the same purchase
            $groupedDuplicates = array_filter($groupedDuplicates, function($group) {
                return $group['has_same_purchase'] === true;
            });
            $groupedDuplicates = array_values($groupedDuplicates); // Re-index array
        } elseif ($samePurchaseFilter === 'different_purchase') {
            // Only show groups where items are in different purchases
            $groupedDuplicates = array_filter($groupedDuplicates, function($group) {
                return $group['has_same_purchase'] === false;
            });
            $groupedDuplicates = array_values($groupedDuplicates); // Re-index array
        }

        return response()->json([
            'success' => true,
            'total_duplicate_codes' => count($groupedDuplicates),
            'total_items' => array_sum(array_column($groupedDuplicates, 'count')),
            'duplicates' => $groupedDuplicates,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'chargement_filter' => $chargementFilter,
                'weight_filter' => $weightFilter,
                'same_purchase_filter' => $samePurchaseFilter,
                'cooperative_reference' => $cooperativeReference,
            ],
        ]);
    }
}
