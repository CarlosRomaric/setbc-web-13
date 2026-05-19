<?php

namespace App\Http\Controllers;

use App\Models\Chargement;
use App\Models\ChargementItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChargementItemMigrationController extends Controller
{
    /**
     * Display the chargement item migration interface
     */
    public function index()
    {
        return view('developer.chargement-item-migration');
    }

    /**
     * Preview the migration: show items that will be moved and weight impact
     */
    public function preview(Request $request)
    {
        $request->validate([
            'source_reference' => 'required|string',
            'target_reference' => 'required|string',
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        $sourceRef = $request->input('source_reference');
        $targetRef = $request->input('target_reference');
        $dateFrom = Carbon::parse($request->input('date_from'))->format('Y-m-d');
        $dateTo = Carbon::parse($request->input('date_to'))->format('Y-m-d');

        // Find both chargements
        $source = Chargement::where('reference', $sourceRef)->with('speculation')->first();
        $target = Chargement::where('reference', $targetRef)->with('speculation')->first();

        if (!$source) {
            return response()->json([
                'success' => false,
                'message' => "Chargement source avec la reference '{$sourceRef}' introuvable.",
            ], 404);
        }

        if (!$target) {
            return response()->json([
                'success' => false,
                'message' => "Chargement destination avec la reference '{$targetRef}' introuvable.",
            ], 404);
        }

        if ($source->id === $target->id) {
            return response()->json([
                'success' => false,
                'message' => "Les deux references correspondent au meme chargement.",
            ], 400);
        }

        // Get current weights
        $sourceCurrentWeight = $source->chargementItems()->sum('weight');
        $targetCurrentWeight = $target->chargementItems()->sum('weight');

        // Get items to migrate (from source, within date range)
        $itemsToMigrate = $source->chargementItems()
            ->with(['sealed', 'storage', 'user'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->orderBy('created_at', 'asc')
            ->get();

        $migrateWeight = $itemsToMigrate->sum('weight');

        // Build items list for display
        $itemsList = $itemsToMigrate->map(function ($item) {
            return [
                'id' => $item->id,
                'sealed_code' => $item->sealed ? $item->sealed->code : 'N/A',
                'weight' => (float) $item->weight,
                'storage' => $item->storage ? $item->storage->label : 'N/A',
                'user' => $item->user ? ($item->user->firstname . ' ' . $item->user->lastname) : 'N/A',
                'created_at' => $item->created_at instanceof \Carbon\Carbon
                    ? $item->created_at->format('Y-m-d H:i:s')
                    : $item->created_at,
            ];
        });

        return response()->json([
            'success' => true,
            'source' => [
                'id' => $source->id,
                'reference' => $source->reference,
                'speculation' => $source->speculation ? $source->speculation->label : 'N/A',
                'status' => $source->status,
                'date' => $source->date,
                'quantity' => (float) $source->quantity,
                'current_weight' => (float) $sourceCurrentWeight,
                'weight_after' => (float) ($sourceCurrentWeight - $migrateWeight),
                'items_count' => $source->chargementItems()->count(),
                'items_count_after' => $source->chargementItems()->count() - $itemsToMigrate->count(),
            ],
            'target' => [
                'id' => $target->id,
                'reference' => $target->reference,
                'speculation' => $target->speculation ? $target->speculation->label : 'N/A',
                'status' => $target->status,
                'date' => $target->date,
                'quantity' => (float) $target->quantity,
                'current_weight' => (float) $targetCurrentWeight,
                'weight_after' => (float) ($targetCurrentWeight + $migrateWeight),
                'items_count' => $target->chargementItems()->count(),
                'items_count_after' => $target->chargementItems()->count() + $itemsToMigrate->count(),
            ],
            'migration' => [
                'items_count' => $itemsToMigrate->count(),
                'total_weight' => (float) $migrateWeight,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'items' => $itemsList,
            ],
        ]);
    }

    /**
     * Execute the migration: move items from source to target chargement
     */
    public function migrate(Request $request)
    {
        $request->validate([
            'source_reference' => 'required|string',
            'target_reference' => 'required|string',
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        $sourceRef = $request->input('source_reference');
        $targetRef = $request->input('target_reference');
        $dateFrom = Carbon::parse($request->input('date_from'))->format('Y-m-d');
        $dateTo = Carbon::parse($request->input('date_to'))->format('Y-m-d');

        $source = Chargement::where('reference', $sourceRef)->first();
        $target = Chargement::where('reference', $targetRef)->first();

        if (!$source || !$target) {
            return response()->json([
                'success' => false,
                'message' => 'Un ou les deux chargements sont introuvables.',
            ], 404);
        }

        if ($source->id === $target->id) {
            return response()->json([
                'success' => false,
                'message' => 'Les deux references correspondent au meme chargement.',
            ], 400);
        }

        // Get items to migrate
        $itemsToMigrate = $source->chargementItems()
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->get();

        if ($itemsToMigrate->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun element trouve dans la plage de dates specifiee.',
            ]);
        }

        DB::beginTransaction();

        try {
            $migratedCount = 0;
            $migratedWeight = 0;

            foreach ($itemsToMigrate as $item) {
                Log::info("Migrating chargement item", [
                    'item_id' => $item->id,
                    'from_chargement' => $sourceRef,
                    'to_chargement' => $targetRef,
                    'sealed_id' => $item->sealed_id,
                    'weight' => $item->weight,
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user()->name ?? 'Unknown',
                ]);

                $item->chargement_id = $target->id;
                $item->save();

                $migratedCount++;
                $migratedWeight += $item->weight;
            }

            DB::commit();

            // Get updated weights
            $sourceNewWeight = $source->chargementItems()->sum('weight');
            $targetNewWeight = $target->chargementItems()->sum('weight');

            Log::info("Chargement item migration completed", [
                'source_reference' => $sourceRef,
                'target_reference' => $targetRef,
                'items_migrated' => $migratedCount,
                'weight_migrated' => $migratedWeight,
                'source_new_weight' => $sourceNewWeight,
                'target_new_weight' => $targetNewWeight,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'Unknown',
            ]);

            return response()->json([
                'success' => true,
                'message' => "{$migratedCount} elements migres avec succes ({$migratedWeight} Kg) du chargement {$sourceRef} vers {$targetRef}.",
                'items_migrated' => $migratedCount,
                'weight_migrated' => (float) $migratedWeight,
                'source_new_weight' => (float) $sourceNewWeight,
                'target_new_weight' => (float) $targetNewWeight,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Error migrating chargement items", [
                'source_reference' => $sourceRef,
                'target_reference' => $targetRef,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage(),
            ], 500);
        }
    }
}
