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
        $targetDate = Carbon::parse($date);

        // Base query for date range
        $baseQuery = Purchase::whereBetween('created_at', [
            $targetDate->startOfDay(),
            $targetDate->copy()->endOfDay()
        ]);

        // Get counts using efficient COUNT queries (no data loading)
        $totalCount = (clone $baseQuery)->count();
        $totalWithPush = (clone $baseQuery)->where('amount_push', '>', 0)->count();
        $totalWithCoords = (clone $baseQuery)
            ->where('amount_push', '>', 0)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->count();
        $totalAmount = (clone $baseQuery)->where('amount_push', '>', 0)->sum('amount_push');

        // Get only the purchases we need for the map (with coordinates and joins)
        $purchases = Purchase::select(
                'purchases.id',
                'purchases.reference',
                'purchases.amount_push',
                'purchases.latitude',
                'purchases.longitude',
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
            ])
            ->where('purchases.amount_push', '>', 0) // Only purchases with push payments
            ->whereNotNull('purchases.latitude')
            ->whereNotNull('purchases.longitude')
            ->orderBy('purchases.created_at', 'desc')
            ->get()
            ->each(function ($purchase) {
                // Remove all appends and relationships
                $purchase->makeHidden(['purchase_type', 'purchaseItems', 'purchase_items']);
            });

        return response()->json([
            'data' => $purchases,
            'total' => $totalCount, // Total purchases (all)
            'total_with_push' => $totalWithPush, // Total purchases with push payments
            'total_with_coords' => $purchases->count(), // Total purchases with push AND coordinates (on map)
            'total_amount' => $totalAmount // Total amount from push payments
        ]);
    }
}
