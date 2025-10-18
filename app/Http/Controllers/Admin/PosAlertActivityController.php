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
        $yesterday = $targetDate->copy()->subDay();

        // Get ALL rechargements for the date range for accurate totals
        $allRechargements = Rechargement::whereBetween('created_at', [
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->get();

        // Get rechargements with coordinates for map display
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
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->whereNotNull('delegations.latitude')
            ->whereNotNull('delegations.longitude')
            ->orderBy('rechargements.created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $rechargements,
            'total' => $allRechargements->count(),
            'total_with_coords' => $rechargements->count(),
            'total_amount' => $allRechargements->sum('amount')
        ]);
    }

    public function getPurchases(Request $request)
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        $date = $request->input('date', now()->format('Y-m-d'));
        $targetDate = Carbon::parse($date);
        $yesterday = $targetDate->copy()->subDay();

        // Get ALL purchases for the date range for accurate totals
        $allPurchases = Purchase::whereBetween('created_at', [
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->get();

        // Get purchases with push payments AND coordinates for map display
        $purchases = Purchase::select(
                'purchases.*',
                'delegations.delegation_name',
                DB::raw("CONCAT(farmers.firstname, ' ', farmers.lastname) as farmer_name")
            )
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereBetween('purchases.created_at', [
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->where('purchases.amount_push', '>', 0) // Only purchases with push payments
            ->whereNotNull('purchases.latitude')
            ->whereNotNull('purchases.longitude')
            ->orderBy('purchases.created_at', 'desc')
            ->get();

        // Calculate totals from ALL purchases with push payments (for accurate amount)
        $allPurchasesWithPush = $allPurchases->where('amount_push', '>', 0);

        return response()->json([
            'data' => $purchases,
            'total' => $allPurchases->count(), // Total purchases (all)
            'total_with_push' => $allPurchasesWithPush->count(), // Total purchases with push payments
            'total_with_coords' => $purchases->count(), // Total purchases with push AND coordinates (on map)
            'total_amount' => $allPurchasesWithPush->sum('amount_push') // Total amount from push payments
        ]);
    }
}
