<?php

namespace App\Http\Controllers;

use App\Models\Chargement;
use App\Models\ChargementItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChargementDuplicateRemoverController extends Controller
{
    /**
     * Display the duplicate remover interface
     */
    public function index()
    {
        return view('developer.chargement-duplicate-remover');
    }

    /**
     * Check for duplicates in a chargement
     */
    public function checkDuplicates(Request $request)
    {
        $request->validate([
            'reference' => 'required|string',
        ]);

        $reference = $request->input('reference');

        // Find the chargement by reference
        $chargement = Chargement::where('reference', $reference)->first();

        if (!$chargement) {
            return response()->json([
                'success' => false,
                'message' => "Chargement with reference '{$reference}' not found.",
            ], 404);
        }

        // Get all chargement items with sealed relationship
        $items = $chargement->chargementItems()
            ->with(['sealed', 'storage', 'user'])
            ->orderBy('created_at', 'asc')
            ->get();

        if ($items->isEmpty()) {
            return response()->json([
                'success' => true,
                'chargement' => [
                    'id' => $chargement->id,
                    'reference' => $chargement->reference,
                    'created_at' => $chargement->created_at instanceof \Carbon\Carbon
                        ? $chargement->created_at->format('Y-m-d H:i:s')
                        : $chargement->created_at,
                ],
                'total_items' => 0,
                'duplicates' => [],
                'total_duplicate_groups' => 0,
                'total_duplicate_items' => 0,
            ]);
        }

        // Group items by sealed_id and weight to find duplicates
        $grouped = $items->groupBy(function ($item) {
            return $item->sealed_id . '_' . $item->weight;
        });

        $duplicates = [];
        $totalDuplicateItems = 0;

        foreach ($grouped as $key => $group) {
            if ($group->count() > 1) {
                $firstItem = $group->first();

                $duplicateGroup = [
                    'sealed_id' => $firstItem->sealed_id,
                    'sealed_code' => $firstItem->sealed ? $firstItem->sealed->code : 'N/A',
                    'weight' => (float) $firstItem->weight,
                    'count' => $group->count(),
                    'items' => [],
                ];

                foreach ($group as $index => $item) {
                    $duplicateGroup['items'][] = [
                        'id' => $item->id,
                        'sealed_id' => $item->sealed_id,
                        'sealed_code' => $item->sealed ? $item->sealed->code : 'N/A',
                        'weight' => (float) $item->weight,
                        'storage' => $item->storage ? $item->storage->label : 'N/A',
                        'user' => $item->user ? $item->user->name : 'N/A',
                        'created_at' => $item->created_at instanceof \Carbon\Carbon
                            ? $item->created_at->format('Y-m-d H:i:s')
                            : $item->created_at,
                        'is_first' => $index === 0,
                        'will_be_removed' => $index !== 0,
                    ];
                }

                $duplicates[] = $duplicateGroup;
                $totalDuplicateItems += ($group->count() - 1); // Count items to be removed
            }
        }

        return response()->json([
            'success' => true,
            'chargement' => [
                'id' => $chargement->id,
                'reference' => $chargement->reference,
                'created_at' => $chargement->created_at instanceof \Carbon\Carbon
                    ? $chargement->created_at->format('Y-m-d H:i:s')
                    : $chargement->created_at,
                'speculation' => $chargement->speculation ? $chargement->speculation->label : 'N/A',
            ],
            'total_items' => $items->count(),
            'duplicates' => $duplicates,
            'total_duplicate_groups' => count($duplicates),
            'total_duplicate_items' => $totalDuplicateItems,
        ]);
    }

    /**
     * Remove duplicates from a chargement
     */
    public function removeDuplicates(Request $request)
    {
        $request->validate([
            'reference' => 'required|string',
        ]);

        $reference = $request->input('reference');

        // Find the chargement by reference
        $chargement = Chargement::where('reference', $reference)->first();

        if (!$chargement) {
            return response()->json([
                'success' => false,
                'message' => "Chargement with reference '{$reference}' not found.",
            ], 404);
        }

        // Get all chargement items
        $items = $chargement->chargementItems()->with('sealed')->get();

        if ($items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No items found in this chargement.',
            ]);
        }

        // Group items by sealed_id and weight to find duplicates
        $grouped = $items->groupBy(function ($item) {
            return $item->sealed_id . '_' . $item->weight;
        });

        $duplicatesFound = 0;
        $itemsRemoved = 0;
        $removedItems = [];

        DB::beginTransaction();

        try {
            foreach ($grouped as $key => $group) {
                if ($group->count() > 1) {
                    $duplicatesFound++;

                    // Get sealed_id and weight from the first item
                    $firstItem = $group->first();
                    $sealedId = $firstItem->sealed_id;
                    $weight = $firstItem->weight;
                    $code = $firstItem->sealed ? $firstItem->sealed->code : 'N/A';

                    // Keep the first item, remove the rest
                    $toKeep = $group->first();
                    $toRemove = $group->skip(1);

                    foreach ($toRemove as $item) {
                        // Log the deletion
                        Log::info("Removing duplicate chargement item via web interface", [
                            'chargement_reference' => $reference,
                            'chargement_id' => $chargement->id,
                            'item_id' => $item->id,
                            'sealed_id' => $sealedId,
                            'sealed_code' => $code,
                            'weight' => $weight,
                            'kept_item_id' => $toKeep->id,
                            'user_id' => auth()->id(),
                            'user_name' => auth()->user()->name ?? 'Unknown',
                        ]);

                        $removedItems[] = [
                            'id' => $item->id,
                            'sealed_code' => $code,
                            'weight' => (float) $weight,
                            'created_at' => $item->created_at instanceof \Carbon\Carbon
                                ? $item->created_at->format('Y-m-d H:i:s')
                                : $item->created_at,
                        ];

                        $item->delete();
                        $itemsRemoved++;
                    }
                }
            }

            if ($duplicatesFound === 0) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No duplicates found. All items are unique.',
                ]);
            }

            DB::commit();

            // Log the successful operation
            Log::info("Duplicate chargement items removed via web interface", [
                'chargement_reference' => $reference,
                'chargement_id' => $chargement->id,
                'duplicates_found' => $duplicatesFound,
                'items_removed' => $itemsRemoved,
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'Unknown',
            ]);

            return response()->json([
                'success' => true,
                'message' => "Successfully removed {$itemsRemoved} duplicate items from chargement {$reference}",
                'duplicates_found' => $duplicatesFound,
                'items_removed' => $itemsRemoved,
                'removed_items' => $removedItems,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Error removing duplicate chargement items via web interface", [
                'chargement_reference' => $reference,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error occurred: ' . $e->getMessage(),
            ], 500);
        }
    }
}
