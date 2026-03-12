<?php

namespace App\Http\Controllers;

use App\Models\Agribusiness;
use App\Models\Year;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AgribusinessDashboardSnapshotController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.agribusiness-dashboard-snapshot');
    }

    public function getData(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'reference'  => 'required|string|max:255',
            'date_from'  => 'required|date',
            'date_to'    => 'required|date|after_or_equal:date_from',
        ]);

        $agribusiness = Agribusiness::with('delegation')
            ->where('reference', trim($request->reference))
            ->first();

        if (!$agribusiness) {
            return response()->json([
                'error' => 'Coopérative introuvable avec la référence : ' . $request->reference,
            ], 404);
        }

        $dateFrom = Carbon::parse($request->date_from)->startOfDay();
        $dateTo   = Carbon::parse($request->date_to)->endOfDay();

        $years = Year::with('speculation')->get();

        $statsPerYear = [];

        foreach ($years as $year) {
            // Total purchase weight (kg) for this year within the date range
            $purchaseWeight = DB::table('purchase_items')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->join('users', 'users.id', '=', 'purchases.user_id')
                ->where('users.agribusiness_id', $agribusiness->id)
                ->where('purchases.year_id', $year->id)
                ->whereBetween('purchases.created_at', [$dateFrom, $dateTo])
                ->sum('purchase_items.weight');

            // Number of purchase transactions within the date range
            $totalTransactions = DB::table('purchases')
                ->join('users', 'users.id', '=', 'purchases.user_id')
                ->where('users.agribusiness_id', $agribusiness->id)
                ->where('purchases.year_id', $year->id)
                ->whereBetween('purchases.created_at', [$dateFrom, $dateTo])
                ->count();

            // Number of bags (purchase items) within the date range
            $totalBags = DB::table('purchase_items')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->join('users', 'users.id', '=', 'purchases.user_id')
                ->where('users.agribusiness_id', $agribusiness->id)
                ->where('purchases.year_id', $year->id)
                ->whereBetween('purchases.created_at', [$dateFrom, $dateTo])
                ->count();

            // Total chargement weight (kg) for this year within the date range
            $chargementWeight = DB::table('chargement_items')
                ->join('chargements', 'chargements.id', '=', 'chargement_items.chargement_id')
                ->join('users', 'users.id', '=', 'chargements.user_id')
                ->where('users.agribusiness_id', $agribusiness->id)
                ->where('chargements.year_id', $year->id)
                ->whereBetween('chargements.created_at', [$dateFrom, $dateTo])
                ->sum('chargement_items.weight');

            // Number of chargements within the date range
            $totalChargements = DB::table('chargements')
                ->join('users', 'users.id', '=', 'chargements.user_id')
                ->where('users.agribusiness_id', $agribusiness->id)
                ->where('chargements.year_id', $year->id)
                ->whereBetween('chargements.created_at', [$dateFrom, $dateTo])
                ->count();

            $chargedPct = $purchaseWeight > 0
                ? round(($chargementWeight / $purchaseWeight) * 100, 2)
                : 0;

            $statsPerYear[] = [
                'year_name'             => $year->year,
                'speculation_name'      => $year->speculation ? $year->speculation->speculation_name : 'N/A',
                'is_active'             => (bool) $year->state,
                'purchase_weight_kg'    => (float) $purchaseWeight,
                'purchase_weight_t'     => round($purchaseWeight / 1000, 3),
                'total_transactions'    => (int) $totalTransactions,
                'total_bags'            => (int) $totalBags,
                'chargement_weight_kg'  => (float) $chargementWeight,
                'chargement_weight_t'   => round($chargementWeight / 1000, 3),
                'total_chargements'     => (int) $totalChargements,
                'actual_stock_kg'       => (float) ($purchaseWeight - $chargementWeight),
                'actual_stock_t'        => round(($purchaseWeight - $chargementWeight) / 1000, 3),
                'charged_percentage'    => $chargedPct,
            ];
        }

        // Grand totals across all years
        $totalPurchaseKg    = array_sum(array_column($statsPerYear, 'purchase_weight_kg'));
        $totalChargementKg  = array_sum(array_column($statsPerYear, 'chargement_weight_kg'));

        return response()->json([
            'agribusiness' => [
                'name'       => $agribusiness->name,
                'reference'  => $agribusiness->reference,
                'sigle'      => $agribusiness->sigle,
                'delegation' => $agribusiness->delegation ? $agribusiness->delegation->delegation_name : 'N/A',
                'city'       => $agribusiness->city,
                'manager'    => $agribusiness->manager,
                'phone'      => $agribusiness->phone,
                'status'     => $agribusiness->status == 1 ? 'Actif' : 'Inactif',
            ],
            'date_from' => $dateFrom->format('d/m/Y'),
            'date_to'   => $dateTo->format('d/m/Y'),
            'stats_per_year' => $statsPerYear,
            'totals' => [
                'purchase_weight_kg'   => $totalPurchaseKg,
                'purchase_weight_t'    => round($totalPurchaseKg / 1000, 3),
                'chargement_weight_kg' => $totalChargementKg,
                'chargement_weight_t'  => round($totalChargementKg / 1000, 3),
                'actual_stock_kg'      => $totalPurchaseKg - $totalChargementKg,
                'actual_stock_t'       => round(($totalPurchaseKg - $totalChargementKg) / 1000, 3),
                'charged_percentage'   => $totalPurchaseKg > 0
                    ? round(($totalChargementKg / $totalPurchaseKg) * 100, 2)
                    : 0,
                'total_transactions'   => array_sum(array_column($statsPerYear, 'total_transactions')),
                'total_bags'           => array_sum(array_column($statsPerYear, 'total_bags')),
                'total_chargements'    => array_sum(array_column($statsPerYear, 'total_chargements')),
            ],
        ]);
    }
}
