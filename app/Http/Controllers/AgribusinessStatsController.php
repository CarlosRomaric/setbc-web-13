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

        // Step 1: Pre-calculate chargement weights in a CTE-like approach using a separate query
        // This avoids SQL Server's parameter binding limitation
        $chargementWeights = DB::table('chargement_items as ci')
            ->select(
                'u.agribusiness_id',
                DB::raw('COALESCE(SUM(ci.weight) / 1000, 0) as total_chargement_weight_kg')
            )
            ->join('users as u', 'ci.user_id', '=', 'u.id')
            ->join('chargements as c', 'ci.chargement_id', '=', 'c.id')
            ->whereRaw('c.year_id = ?', [$currentYear->id])
            ->groupBy('u.agribusiness_id');

        // Step 2: Build main query with optimized joins
        $query = DB::table('agribusinesses')
            ->select(
                'agribusinesses.id',
                'agribusinesses.name',
                'agribusinesses.reference',
                'delegations.delegation_name',
                DB::raw('COALESCE(SUM(DISTINCT purchase_items.weight) / 1000, 0) as total_purchase_weight_kg'),
                DB::raw('COALESCE(chargement_weights.total_chargement_weight_kg, 0) as total_chargement_weight_kg')
            )
            ->leftJoin('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->leftJoinSub($chargementWeights, 'chargement_weights', function ($join) {
                $join->on('agribusinesses.id', '=', 'chargement_weights.agribusiness_id');
            })
            ->leftJoin('users', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('purchases', function ($join) use ($currentYear) {
                $join->on('purchases.user_id', '=', 'users.id')
                     ->where('purchases.year_id', '=', $currentYear->id);
            })
            ->leftJoin('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id');

        // Apply search filter - use simple equality for exact match or LIKE for partial match
        if ($search) {
            $query->where(function ($q) use ($search) {
                // Try exact match first (more efficient for SQL Server)
                $q->where('agribusinesses.reference', '=', $search)
                  ->orWhere('agribusinesses.name', '=', $search)
                  // Fall back to LIKE for partial matches
                  ->orWhere('agribusinesses.reference', 'like', $search . '%')
                  ->orWhere('agribusinesses.name', 'like', '%' . $search . '%');
            });
        }

        $topAgribusinesses = $query
            ->groupBy(
                'agribusinesses.id',
                'agribusinesses.name',
                'agribusinesses.reference',
                'delegations.delegation_name',
                'chargement_weights.total_chargement_weight_kg'
            )
            ->orderByDesc('total_purchase_weight_kg')
            ->limit(50)
            ->get();

        // Get total chargement items created since the beginning of current year
        $yearStartDate = now()->startOfYear();
        $totalChargementItems = ChargementItem::where('created_at', '>=', $yearStartDate)
            ->count();

        // Get total weight of chargement items
        $totalChargementWeight = ChargementItem::where('created_at', '>=', $yearStartDate)
            ->sum('weight');

        return view('agribusiness-stats.index', [
            'currentYear' => $currentYear,
            'topAgribusinesses' => $topAgribusinesses,
            'totalChargementItems' => $totalChargementItems,
            'totalChargementWeight' => $totalChargementWeight / 1000, // Convert to kg
            'yearStartDate' => $yearStartDate,
            'search' => $search,
        ]);
    }
}
