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

    public function getRechargements(Request $request)
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        $date = $request->input('date', now()->format('Y-m-d'));
        $targetDate = Carbon::parse($date);
        $yesterday = $targetDate->copy()->subDay();

        // Get rechargements for today and yesterday
        // Note: Will use delegation coordinates when migration is run
        $rechargements = Rechargement::select(
                'rechargements.*',
                'delegations.delegation_name',
                'agribusinesses.name as agribusiness_name'
            )
            ->join('users', 'rechargements.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('rechargements.created_at', [
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->orderBy('rechargements.created_at', 'desc')
            ->get();

        // Add coordinates from delegation if available
        $rechargements = $rechargements->map(function ($rechargement) {
            // Check if delegation has coordinates (after migration)
            if (isset($rechargement->delegation) &&
                property_exists($rechargement, 'latitude') &&
                property_exists($rechargement, 'longitude')) {
                $rechargement->latitude = $rechargement->latitude;
                $rechargement->longitude = $rechargement->longitude;
            } else {
                // For now, set as null until migration is run
                $rechargement->latitude = null;
                $rechargement->longitude = null;
            }
            return $rechargement;
        });

        // Filter out items without coordinates for map display
        $rechargementsWithCoords = $rechargements->filter(function ($item) {
            return $item->latitude !== null && $item->longitude !== null;
        })->values();

        $totalAmount = $rechargements->sum('amount');

        return response()->json([
            'data' => $rechargementsWithCoords,
            'total' => $rechargements->count(),
            'total_amount' => $totalAmount
        ]);
    }

    public function getPurchases(Request $request)
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        $date = $request->input('date', now()->format('Y-m-d'));
        $targetDate = Carbon::parse($date);
        $yesterday = $targetDate->copy()->subDay();

        // Get purchases for today and yesterday using purchase's own coordinates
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

        $totalAmount = $purchases->sum('amount_push');

        return response()->json([
            'data' => $purchases,
            'total' => $purchases->count(),
            'total_amount' => $totalAmount
        ]);
    }
}
