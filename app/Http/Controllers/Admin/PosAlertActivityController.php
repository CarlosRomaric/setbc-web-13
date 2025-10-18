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

        // Get rechargements for today and yesterday with delegation coordinates
        $rechargements = Rechargement::select(
                'rechargements.*',
                'delegations.delegation_name',
                'delegations.latitude',
                'delegations.longitude',
                'agribusinesses.name as agribusiness_name'
            )
            ->join('users', 'rechargements.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_name', '=', 'delegations.delegation_name')
            ->whereBetween('rechargements.created_at', [
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->whereNotNull('delegations.latitude')
            ->whereNotNull('delegations.longitude')
            ->orderBy('rechargements.created_at', 'desc')
            ->get();

        $totalAmount = $rechargements->sum('amount');

        return response()->json([
            'data' => $rechargements,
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

        // Get purchases for today and yesterday with delegation coordinates and amount_push
        $purchases = Purchase::select(
                'purchases.*',
                'delegations.delegation_name',
                'delegations.latitude',
                'delegations.longitude',
                DB::raw("CONCAT(farmers.firstname, ' ', farmers.lastname) as farmer_name")
            )
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_name', '=', 'delegations.delegation_name')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereBetween('purchases.created_at', [
                $yesterday->startOfDay(),
                $targetDate->endOfDay()
            ])
            ->where('purchases.amount_push', '>', 0) // Only purchases with push payments
            ->whereNotNull('delegations.latitude')
            ->whereNotNull('delegations.longitude')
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
