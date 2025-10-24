<?php

namespace App\Http\Controllers;

use App\Models\Agribusiness;
use App\Models\Year;
use App\Models\ChargementItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgribusinessStatsController extends Controller
{
    /**
     * Display agribusiness statistics for developers
     *
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        // Check if user has DEVELOPER role
        if (!$request->user()->isDeveloper()) {
            abort(403, 'Access denied. DEVELOPER role required.');
        }

        // Get current active year
        $currentYear = Year::where('state', 1)->first();

        if (!$currentYear) {
            return view('agribusiness-stats.index', [
                'currentYear' => null,
                'topAgribusinesses' => collect([]),
                'totalChargementItems' => 0,
            ]);
        }

        // Get search parameter
        $search = $request->input('search');

        // Get all agribusinesses first
        $agribusinessesQuery = DB::table('agribusinesses')
            ->select(
                'agribusinesses.id',
                'agribusinesses.name',
                'agribusinesses.reference',
                'delegations.delegation_name'
            )
            ->leftJoin('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id');

        // Apply search filter
        if ($search) {
            $agribusinessesQuery->where(function ($q) use ($search) {
                $q->where('agribusinesses.reference', 'like', '%' . $search . '%')
                  ->orWhere('agribusinesses.name', 'like', '%' . $search . '%');
            });
        }

        $agribusinesses = $agribusinessesQuery->get();

        // Get agribusiness IDs for filtering
        $agribusinessIds = $agribusinesses->pluck('id')->toArray();

        // If we have results, calculate weights
        if (!empty($agribusinessIds)) {
            // Calculate purchase weights per agribusiness (values already in kg)
            $purchaseWeights = DB::table('purchase_items')
                ->select(
                    'users.agribusiness_id',
                    DB::raw('SUM(CAST(purchase_items.weight as DECIMAL(18,2))) as total_weight')
                )
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('purchases.year_id', $currentYear->id)
                ->whereIn('users.agribusiness_id', $agribusinessIds)
                ->groupBy('users.agribusiness_id')
                ->pluck('total_weight', 'agribusiness_id');

            // Calculate chargement weights and counts per agribusiness (values already in kg)
            $chargementData = DB::table('chargement_items')
                ->select(
                    'users.agribusiness_id',
                    DB::raw('SUM(CAST(chargement_items.weight as DECIMAL(18,2))) as total_weight'),
                    DB::raw('COUNT(DISTINCT chargements.id) as total_count')
                )
                ->join('chargements', 'chargement_items.chargement_id', '=', 'chargements.id')
                ->join('users', 'chargement_items.user_id', '=', 'users.id')
                ->where('chargements.year_id', $currentYear->id)
                ->whereIn('users.agribusiness_id', $agribusinessIds)
                ->groupBy('users.agribusiness_id')
                ->get()
                ->keyBy('agribusiness_id');

            // Merge the data
            $topAgribusinesses = $agribusinesses->map(function ($agribusiness) use ($purchaseWeights, $chargementData) {
                $agribusiness->total_purchase_weight_kg = $purchaseWeights->get($agribusiness->id, 0) ?? 0;

                $chargementInfo = $chargementData->get($agribusiness->id);
                $agribusiness->total_chargement_weight_kg = $chargementInfo ? ($chargementInfo->total_weight ?? 0) : 0;
                $agribusiness->total_chargement_count = $chargementInfo ? ($chargementInfo->total_count ?? 0) : 0;

                return $agribusiness;
            })->sortByDesc('total_chargement_count')->take(50)->values();
        } else {
            $topAgribusinesses = collect([]);
        }

        // Get total chargement items created since the beginning of current year
        $yearStartDate = now()->startOfYear();
        $totalChargementItems = ChargementItem::where('created_at', '>=', $yearStartDate)
            ->count();

        // Get total weight of chargement items (already in kg)
        $totalChargementWeight = ChargementItem::where('created_at', '>=', $yearStartDate)
            ->sum('weight');

        return view('agribusiness-stats.index', [
            'currentYear' => $currentYear,
            'topAgribusinesses' => $topAgribusinesses,
            'totalChargementItems' => $totalChargementItems,
            'totalChargementWeight' => $totalChargementWeight, // Already in kg
            'yearStartDate' => $yearStartDate,
            'search' => $search,
        ]);
    }
}
