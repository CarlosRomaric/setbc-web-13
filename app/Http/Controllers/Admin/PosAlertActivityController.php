<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rechargement;
use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PosAlertActivityController extends Controller
{
    public function index()
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        return view('backend.pos-alert-activity.index');
    }

    public function map()
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        return response()->file(public_path('pos-map.html'));
    }

    public function getRechargements(Request $request)
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        $date = $request->input('date', now()->format('Y-m-d'));
        $targetDate = Carbon::parse($date);

        // Base query for date range
        $baseQuery = Rechargement::whereBetween('created_at', [
            $targetDate->startOfDay(),
            $targetDate->copy()->endOfDay()
        ]);

        // Get counts using efficient COUNT/SUM queries (no data loading)
        $totalCount = (clone $baseQuery)->count();
        $totalAmount = (clone $baseQuery)->sum('amount');

        // Get only rechargements with coordinates for map display
        $rechargements = Rechargement::select(
                'rechargements.*',
                'delegations.delegation_name',
                'delegations.latitude',
                'delegations.longitude',
                'agribusinesses.name as agribusiness_name'
            )
            ->join('users', 'rechargements.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('rechargements.created_at', [
                $targetDate->startOfDay(),
                $targetDate->copy()->endOfDay()
            ])
            ->whereNotNull('delegations.latitude')
            ->whereNotNull('delegations.longitude')
            ->orderBy('rechargements.created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $rechargements,
            'total' => $totalCount,
            'total_with_coords' => $rechargements->count(),
            'total_amount' => $totalAmount
        ]);
    }

    public function getPurchases(Request $request)
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        $date = $request->input('date', now()->format('Y-m-d'));
        $onlyWithPush = $request->input('only_with_push', '1') === '1'; // Default to true
        $targetDate = Carbon::parse($date);

        // Base query for date range
        $baseQuery = Purchase::whereBetween('created_at', [
            $targetDate->startOfDay(),
            $targetDate->copy()->endOfDay()
        ]);

        // Apply amount_push filter if requested
        if ($onlyWithPush) {
            $baseQuery = $baseQuery->where('amount_push', '>', 0);
        }

        // Get counts using efficient COUNT queries (no data loading)
        $totalCount = (clone $baseQuery)->count();
        $totalWithPush = (clone $baseQuery)->where('amount_push', '>', 0)->count();
        $totalWithCoords = (clone $baseQuery)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->count();
        $totalAmount = (clone $baseQuery)->sum('amount_push');

        // Get purchases with their own coordinates OR delegation coordinates
        // Use COALESCE to fallback to delegation coordinates
        $purchasesQuery = Purchase::select(
                'purchases.id',
                'purchases.reference',
                'purchases.amount_push',
                DB::raw("COALESCE(purchases.latitude, delegations.latitude) as latitude"),
                DB::raw("COALESCE(purchases.longitude, delegations.longitude) as longitude"),
                DB::raw("CASE WHEN purchases.latitude IS NULL THEN 1 ELSE 0 END as use_agribusiness_coords"),
                'purchases.total_weight as weight',
                'purchases.created_at',
                'delegations.delegation_name',
                DB::raw("CONCAT(farmers.firstname, ' ', farmers.lastname) as farmer_name")
            )
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereBetween('purchases.created_at', [
                $targetDate->startOfDay(),
                $targetDate->copy()->endOfDay()
            ]);

        // Apply amount_push filter if requested
        if ($onlyWithPush) {
            $purchasesQuery = $purchasesQuery->where('purchases.amount_push', '>', 0);
        }

        $purchases = $purchasesQuery
            // Must have coordinates from purchase OR delegation (at least one source)
            ->whereRaw('(purchases.latitude IS NOT NULL AND purchases.longitude IS NOT NULL) OR (delegations.latitude IS NOT NULL AND delegations.longitude IS NOT NULL)')
            ->orderBy('purchases.created_at', 'desc')
            ->get()
            ->filter(function ($purchase) {
                // Extra safety: filter out any with null final coordinates
                return $purchase->latitude !== null && $purchase->longitude !== null;
            })
            ->values()
            ->each(function ($purchase) {
                $purchase->makeHidden(['purchase_type', 'purchaseItems', 'purchase_items']);
            });

        return response()->json([
            'data' => $purchases,
            'total' => $totalCount,
            'total_with_push' => $totalWithPush,
            'total_with_coords' => $totalWithCoords, // Only purchases with actual GPS coords
            'total_amount' => $totalAmount
        ]);
    }
}
