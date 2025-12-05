<?php

namespace App\Http\Controllers;

use App\Models\ChargementItem;
use App\Models\Chargement;
use App\Models\Sealed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DuplicateSealedChargementController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.duplicate-sealed-chargements');
    }

    /**
     * Get database driver to handle SQL Server specific queries
     */
    private function getDatabaseDriver()
    {
        return DB::connection()->getDriverName();
    }

    /**
     * Build GROUP_CONCAT equivalent based on database driver
     */
    private function getGroupConcatSql($column, $separator = '|||', $orderBy = null, $distinct = false)
    {
        $driver = $this->getDatabaseDriver();

        if ($driver === 'sqlsrv') {
            // SQL Server uses STRING_AGG (SQL Server 2017+)
            // Note: SQL Server doesn't support DISTINCT with STRING_AGG + WITHIN GROUP
            // If distinct is needed with ordering, we need a workaround
            if ($distinct && $orderBy) {
                // Use subquery with DISTINCT and ROW_NUMBER for ordering
                return "STRING_AGG({$column}, '{$separator}')";
            } elseif ($distinct) {
                return "STRING_AGG(DISTINCT {$column}, '{$separator}')";
            } elseif ($orderBy) {
                return "STRING_AGG({$column}, '{$separator}') WITHIN GROUP (ORDER BY {$orderBy})";
            } else {
                return "STRING_AGG({$column}, '{$separator}')";
            }
        } else {
            // MySQL/MariaDB uses GROUP_CONCAT
            $distinctClause = $distinct ? 'DISTINCT ' : '';
            $orderClause = $orderBy ? " ORDER BY $orderBy" : '';
            return "GROUP_CONCAT({$distinctClause}{$column}{$orderClause} SEPARATOR '{$separator}')";
        }
    }

    /**
     * Get TIMESTAMPDIFF equivalent based on database driver
     */
    private function getTimeDiffSql($startDate, $endDate)
    {
        $driver = $this->getDatabaseDriver();

        if ($driver === 'sqlsrv') {
            // SQL Server uses DATEDIFF
            return "DATEDIFF(SECOND, {$startDate}, {$endDate})";
        } else {
            // MySQL uses TIMESTAMPDIFF
            return "TIMESTAMPDIFF(SECOND, {$startDate}, {$endDate})";
        }
    }

    public function getDuplicates(Request $request)
    {
        $this->authorize('viewDeveloper');

        $perPage = $request->get('perPage', 20);
        $raceConditionFilter = $request->get('race_condition'); // 'yes', 'no', or null (all)
        $chargementStatusFilter = $request->get('chargement_status'); // 'Terminé', 'En cours', etc.
        $driver = $this->getDatabaseDriver();

        // Build the query based on database driver
        // For SQL Server, we can't use DISTINCT with ORDER BY in STRING_AGG
        // So we aggregate chargement_id without DISTINCT (duplicates will be filtered in PHP)
        $query = DB::table('chargement_items as ci1')
            ->select(
                'ci1.sealed_id',
                DB::raw('COUNT(*) as duplicate_count'),
                DB::raw($this->getGroupConcatSql('ci1.chargement_id', '|||', 'ci1.created_at', false) . ' as chargement_ids'),
                DB::raw($this->getGroupConcatSql('ci1.id', '|||', 'ci1.created_at') . ' as item_ids'),
                DB::raw($this->getGroupConcatSql('CAST(ci1.weight AS VARCHAR(50))', '|||', 'ci1.created_at') . ' as weights'),
                DB::raw('MIN(ci1.created_at) as first_created'),
                DB::raw('MAX(ci1.created_at) as last_created'),
                DB::raw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' as time_diff_seconds')
            )
            ->whereNotNull('ci1.sealed_id')
            ->groupBy('ci1.sealed_id')
            ->havingRaw('COUNT(*) > 1');

        // Apply race condition filter
        if ($raceConditionFilter === 'yes') {
            // Only show race conditions (time diff <= 5 seconds)
            $query->havingRaw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' <= 5');
        } elseif ($raceConditionFilter === 'no') {
            // Exclude race conditions (time diff > 5 seconds)
            $query->havingRaw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' > 5');
        }

        // Apply chargement status filter
        if ($chargementStatusFilter) {
            $query->whereExists(function ($subquery) use ($chargementStatusFilter) {
                $subquery->select(DB::raw(1))
                    ->from('chargements as c')
                    ->whereRaw('c.id = ci1.chargement_id')
                    ->where('c.status', '=', $chargementStatusFilter);
            });
        }

        $query->orderByDesc('duplicate_count');

        $duplicates = $query->paginate($perPage);

        // Enrich the data with sealed codes and chargement references
        $duplicates->getCollection()->transform(function ($item) {
            // Get sealed code
            $sealed = Sealed::find($item->sealed_id);
            $item->sealed_code = $sealed ? $sealed->code : 'N/A';

            // Get chargement references - use chunks to avoid parameter limit
            $chargementIds = explode('|||', $item->chargement_ids);
            $chargementIds = array_filter($chargementIds); // Remove empty values
            $chargementIds = array_unique($chargementIds); // Remove duplicates (for SQL Server compatibility)

            $item->chargements_info = [];

            // Process in chunks of 1000 to avoid SQL Server 2100 parameter limit
            $chunks = array_chunk($chargementIds, 1000);
            foreach ($chunks as $chunk) {
                $chargements = Chargement::whereIn('id', $chunk)
                    ->select('id', 'reference', 'status', 'created_at')
                    ->get()
                    ->keyBy('id');

                foreach ($chunk as $chargementId) {
                    if (isset($chargements[$chargementId])) {
                        $chargement = $chargements[$chargementId];

                        // Handle created_at - it could be a Carbon instance or string
                        $createdAt = $chargement->created_at;
                        if (is_string($createdAt)) {
                            // It's a string from DB::table query
                            $createdAt = date('Y-m-d H:i:s', strtotime($createdAt));
                        } elseif ($createdAt instanceof \Carbon\Carbon) {
                            // It's a Carbon instance from Eloquent
                            $createdAt = $createdAt->format('Y-m-d H:i:s');
                        } else {
                            $createdAt = (string) $createdAt;
                        }

                        $item->chargements_info[] = [
                            'id' => $chargementId,
                            'reference' => $chargement->reference,
                            'status' => $chargement->status,
                            'created_at' => $createdAt,
                        ];
                    }
                }
            }

            // Parse weights
            $item->weights_array = explode('|||', $item->weights);
            $item->item_ids_array = explode('|||', $item->item_ids);

            // Determine if it's a race condition (created within 5 seconds)
            $item->is_race_condition = $item->time_diff_seconds <= 5;

            return $item;
        });

        return response()->json([
            'success' => true,
            'data' => $duplicates
        ]);
    }

    public function getChargementStatuses(Request $request)
    {
        $this->authorize('viewDeveloper');

        // Get distinct chargement statuses from duplicates
        $statuses = DB::table('chargement_items as ci')
            ->join(DB::raw('(
                SELECT sealed_id
                FROM chargement_items
                WHERE sealed_id IS NOT NULL
                GROUP BY sealed_id
                HAVING COUNT(*) > 1
            ) as duplicates'), 'ci.sealed_id', '=', 'duplicates.sealed_id')
            ->join('chargements as c', 'ci.chargement_id', '=', 'c.id')
            ->select('c.status')
            ->distinct()
            ->orderBy('c.status')
            ->pluck('status');

        return response()->json([
            'success' => true,
            'statuses' => $statuses
        ]);
    }

    public function getStatistics(Request $request)
    {
        $this->authorize('viewDeveloper');

        $driver = $this->getDatabaseDriver();

        // Use JOIN approach instead of WHERE IN to avoid parameter limits
        // Total duplicates statistics
        $stats = DB::table('chargement_items as ci')
            ->join(DB::raw('(
                SELECT sealed_id
                FROM chargement_items
                WHERE sealed_id IS NOT NULL
                GROUP BY sealed_id
                HAVING COUNT(*) > 1
            ) as duplicates'), 'ci.sealed_id', '=', 'duplicates.sealed_id')
            ->select(
                DB::raw('COUNT(DISTINCT ci.sealed_id) as total_sealed_with_duplicates'),
                DB::raw('COUNT(*) as total_duplicate_records')
            )
            ->first();

        $stats->records_to_remove = $stats->total_duplicate_records - $stats->total_sealed_with_duplicates;

        // Get distribution by duplicate count
        $distribution = DB::table(DB::raw('(
            SELECT sealed_id, COUNT(*) as dup_count
            FROM chargement_items
            WHERE sealed_id IS NOT NULL
            GROUP BY sealed_id
            HAVING COUNT(*) > 1
        ) as dups'))
            ->select(
                'dup_count',
                DB::raw('COUNT(*) as sealed_count')
            )
            ->groupBy('dup_count')
            ->orderBy('dup_count')
            ->get();

        // Race condition analysis - use JOIN to avoid parameter limits
        $raceConditionsQuery = DB::table('chargement_items as ci')
            ->join(DB::raw('(
                SELECT sealed_id
                FROM chargement_items
                WHERE sealed_id IS NOT NULL
                GROUP BY sealed_id
                HAVING COUNT(*) > 1
            ) as duplicates'), 'ci.sealed_id', '=', 'duplicates.sealed_id')
            ->select('ci.sealed_id')
            ->groupBy('ci.sealed_id')
            ->havingRaw($this->getTimeDiffSql('MIN(ci.created_at)', 'MAX(ci.created_at)') . ' <= 5');

        $stats->likely_race_conditions = $raceConditionsQuery->count();

        // Get affected chargements count - use JOIN approach
        $affectedChargements = DB::table('chargement_items as ci')
            ->join(DB::raw('(
                SELECT sealed_id
                FROM chargement_items
                WHERE sealed_id IS NOT NULL
                GROUP BY sealed_id
                HAVING COUNT(*) > 1
            ) as duplicates'), 'ci.sealed_id', '=', 'duplicates.sealed_id')
            ->select(DB::raw('COUNT(DISTINCT ci.chargement_id) as affected_chargements'))
            ->first();

        $stats->affected_chargements = $affectedChargements->affected_chargements;

        // Recent duplicates (last 7 days) - use JOIN approach
        $recentDuplicates = DB::table('chargement_items as ci')
            ->join(DB::raw('(
                SELECT sealed_id
                FROM chargement_items
                WHERE sealed_id IS NOT NULL
                GROUP BY sealed_id
                HAVING COUNT(*) > 1
            ) as duplicates'), 'ci.sealed_id', '=', 'duplicates.sealed_id')
            ->select(DB::raw('COUNT(DISTINCT ci.sealed_id) as recent_duplicates'))
            ->where('ci.created_at', '>=', now()->subDays(7))
            ->first();

        $stats->recent_duplicates_7days = $recentDuplicates->recent_duplicates;

        return response()->json([
            'success' => true,
            'statistics' => $stats,
            'distribution' => $distribution
        ]);
    }

    public function getItemsToDelete(Request $request)
    {
        $this->authorize('viewDeveloper');

        $raceConditionFilter = $request->get('race_condition');
        $chargementStatusFilter = $request->get('chargement_status');

        // Get all sealed_ids that have duplicates with filters applied
        $query = DB::table('chargement_items as ci1')
            ->select('ci1.sealed_id')
            ->whereNotNull('ci1.sealed_id')
            ->groupBy('ci1.sealed_id')
            ->havingRaw('COUNT(*) > 1');

        // Apply race condition filter
        if ($raceConditionFilter === 'yes') {
            $query->havingRaw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' <= 5');
        } elseif ($raceConditionFilter === 'no') {
            $query->havingRaw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' > 5');
        }

        // Apply chargement status filter
        if ($chargementStatusFilter) {
            $query->whereExists(function ($subquery) use ($chargementStatusFilter) {
                $subquery->select(DB::raw(1))
                    ->from('chargements as c')
                    ->whereRaw('c.id = ci1.chargement_id')
                    ->where('c.status', '=', $chargementStatusFilter);
            });
        }

        $duplicateSealedIds = $query->pluck('sealed_id');

        // For each sealed_id, get items to delete (all except the first one by created_at)
        $itemsToDelete = [];
        $totalToDelete = 0;

        foreach ($duplicateSealedIds as $sealedId) {
            $items = ChargementItem::where('sealed_id', $sealedId)
                ->orderBy('created_at')
                ->get();

            // Skip the first (oldest) item, mark the rest for deletion
            foreach ($items->skip(1) as $item) {
                $itemsToDelete[] = [
                    'id' => $item->id,
                    'sealed_id' => $item->sealed_id,
                    'chargement_id' => $item->chargement_id,
                    'weight' => $item->weight,
                    'created_at' => $item->created_at,
                ];
                $totalToDelete++;
            }
        }

        return response()->json([
            'success' => true,
            'items_to_delete' => $itemsToDelete,
            'total_to_delete' => $totalToDelete,
            'total_sealed_ids' => count($duplicateSealedIds)
        ]);
    }

    public function bulkDeleteDuplicates(Request $request)
    {
        $this->authorize('viewDeveloper');

        $raceConditionFilter = $request->get('race_condition');
        $chargementStatusFilter = $request->get('chargement_status');

        try {
            DB::beginTransaction();

            // Get all sealed_ids that have duplicates with filters applied
            $query = DB::table('chargement_items as ci1')
                ->select('ci1.sealed_id')
                ->whereNotNull('ci1.sealed_id')
                ->groupBy('ci1.sealed_id')
                ->havingRaw('COUNT(*) > 1');

            // Apply race condition filter
            if ($raceConditionFilter === 'yes') {
                $query->havingRaw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' <= 5');
            } elseif ($raceConditionFilter === 'no') {
                $query->havingRaw($this->getTimeDiffSql('MIN(ci1.created_at)', 'MAX(ci1.created_at)') . ' > 5');
            }

            // Apply chargement status filter
            if ($chargementStatusFilter) {
                $query->whereExists(function ($subquery) use ($chargementStatusFilter) {
                    $subquery->select(DB::raw(1))
                        ->from('chargements as c')
                        ->whereRaw('c.id = ci1.chargement_id')
                        ->where('c.status', '=', $chargementStatusFilter);
                });
            }

            $duplicateSealedIds = $query->pluck('sealed_id')->toArray();
            $deletedCount = 0;

            // Process in chunks to avoid memory issues
            foreach (array_chunk($duplicateSealedIds, 100) as $chunk) {
                foreach ($chunk as $sealedId) {
                    // Get all items for this sealed_id, ordered by created_at
                    $items = ChargementItem::where('sealed_id', $sealedId)
                        ->orderBy('created_at')
                        ->get();

                    // Delete all except the first (oldest) one
                    foreach ($items->skip(1) as $item) {
                        $item->delete();
                        $deletedCount++;
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Successfully deleted {$deletedCount} duplicate items, keeping the first occurrence for each sealed_id.",
                'deleted_count' => $deletedCount
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error deleting duplicates: ' . $e->getMessage()
            ], 500);
        }
    }

    public function deleteDuplicate(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'item_id' => 'required|exists:chargement_items,id'
        ]);

        try {
            $item = ChargementItem::findOrFail($request->item_id);
            $sealedId = $item->sealed_id;

            $item->delete();

            // Check if there are still duplicates for this sealed_id
            $remainingCount = ChargementItem::where('sealed_id', $sealedId)->count();

            return response()->json([
                'success' => true,
                'message' => 'Duplicate item deleted successfully.',
                'remaining_count' => $remainingCount
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting item: ' . $e->getMessage()
            ], 500);
        }
    }

    public function exportDuplicates(Request $request)
    {
        $this->authorize('viewDeveloper');

        // Use JOIN approach instead of WHERE IN to avoid parameter limits
        // This streams results to avoid memory issues
        $filename = 'duplicate_sealed_chargements_' . date('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');

            // Add BOM for Excel UTF-8 support
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Header row
            fputcsv($file, [
                'Item ID',
                'Sealed ID',
                'Sealed Code',
                'Chargement ID',
                'Chargement Reference',
                'Chargement Status',
                'Weight',
                'Created At'
            ]);

            // Stream data in chunks to avoid memory issues and parameter limits
            DB::table('chargement_items as ci')
                ->join(DB::raw('(
                    SELECT sealed_id
                    FROM chargement_items
                    WHERE sealed_id IS NOT NULL
                    GROUP BY sealed_id
                    HAVING COUNT(*) > 1
                ) as duplicates'), 'ci.sealed_id', '=', 'duplicates.sealed_id')
                ->join('sealeds as s', 'ci.sealed_id', '=', 's.id')
                ->join('chargements as c', 'ci.chargement_id', '=', 'c.id')
                ->select(
                    'ci.id',
                    'ci.sealed_id',
                    'ci.chargement_id',
                    'ci.weight',
                    'ci.created_at',
                    's.code as sealed_code',
                    'c.reference as chargement_reference',
                    'c.status as chargement_status'
                )
                ->orderBy('ci.sealed_id')
                ->orderBy('ci.created_at')
                ->chunk(1000, function ($items) use ($file) {
                    foreach ($items as $item) {
                        fputcsv($file, [
                            $item->id,
                            $item->sealed_id,
                            $item->sealed_code,
                            $item->chargement_id,
                            $item->chargement_reference,
                            $item->chargement_status,
                            $item->weight,
                            $item->created_at
                        ]);
                    }
                });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
