<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Sealed;
use App\Models\Delegation;
use App\Models\Departement;
use Illuminate\Support\Facades\DB;

class SealedRangeVisualizationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.sealed-range-visualization');
    }

    public function getAvailableYears()
    {
        $this->authorize('viewDeveloper');

        try {
            // Extract unique year codes from sealed codes
            // Sealed format: DDYYYYNNNNNN (DD=dept code 2 chars, YYYY=year 4 chars, NNNNNN=seq 6 chars)
            $years = DB::table('sealeds')
                ->selectRaw('SUBSTRING(code, 3, 4) as year_code')
                ->whereRaw('LEN(code) >= 8')
                ->whereRaw('SUBSTRING(code, 3, 4) NOT LIKE \'%[^0-9]%\'')
                ->whereRaw('LEN(SUBSTRING(code, 3, 4)) = 4')
                ->groupBy(DB::raw('SUBSTRING(code, 3, 4)'))
                ->orderByDesc('year_code')
                ->limit(10)
                ->pluck('year_code')
                ->toArray();

            $availableYears = [];
            foreach ($years as $yearCode) {
                // Parse year code like "2324" or "2425"
                $startYear = substr($yearCode, 0, 2);
                $endYear = substr($yearCode, 2, 2);

                $availableYears[] = [
                    'value' => $yearCode,
                    'label' => "20{$startYear}/20{$endYear}",
                ];
            }

            return response()->json([
                'success' => true,
                'years' => $availableYears,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du chargement des années: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getSealedRanges(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'year' => 'required|string|size:4',
        ]);

        $year = $request->year;

        try {
            // Get all delegations with their departements
            $delegations = Delegation::with('departements')->get();

            $sealedRanges = [];
            $totalSealeds = 0;

            foreach ($delegations as $delegation) {
                // Get all department codes (code_ccc) for this delegation
                $deptCodes = $delegation->departements->pluck('code_ccc')->filter()->toArray();

                if (empty($deptCodes)) {
                    continue;
                }

                // Build placeholders for IN clause
                $placeholders = implode(',', array_fill(0, count($deptCodes), '?'));

                // Query sealeds for all department codes belonging to this delegation
                $result = DB::table('sealeds')
                    ->selectRaw('
                        MIN(code) as min_code,
                        MAX(code) as max_code,
                        COUNT(*) as total_count,
                        SUM(CASE WHEN statut = \'USED\' OR statut = \'Utilisé\' THEN 1 ELSE 0 END) as used_count,
                        SUM(CASE WHEN statut = \'NO USED\' OR statut = \'Non utilisé\' THEN 1 ELSE 0 END) as unused_count
                    ')
                    ->whereRaw('SUBSTRING(code, 3, 4) = ?', [$year])
                    ->whereRaw('LEN(code) >= 12')
                    ->whereRaw("SUBSTRING(code, 1, 2) IN ({$placeholders})", $deptCodes)
                    ->first();

                if ($result && $result->total_count > 0) {
                    // Extract the sequential numbers from min/max codes
                    $minSeq = substr($result->min_code, 6, 6);
                    $maxSeq = substr($result->max_code, 6, 6);

                    $sealedRanges[] = [
                        'dept_codes' => $deptCodes,
                        'delegation_name' => $delegation->delegation_name,
                        'min_code' => $result->min_code,
                        'max_code' => $result->max_code,
                        'min_seq' => ltrim($minSeq, '0') ?: '0',
                        'max_seq' => ltrim($maxSeq, '0') ?: '0',
                        'total_count' => (int)$result->total_count,
                        'used_count' => (int)$result->used_count,
                        'unused_count' => (int)$result->unused_count,
                        'usage_percent' => $result->total_count > 0
                            ? round(($result->used_count / $result->total_count) * 100, 1)
                            : 0,
                    ];

                    $totalSealeds += $result->total_count;
                }
            }

            // Sort by delegation name
            usort($sealedRanges, function ($a, $b) {
                return strcmp($a['delegation_name'], $b['delegation_name']);
            });

            return response()->json([
                'success' => true,
                'year' => $year,
                'year_label' => '20' . substr($year, 0, 2) . '/20' . substr($year, 2, 2),
                'total_sealeds' => $totalSealeds,
                'ranges' => $sealedRanges,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du chargement des données: ' . $e->getMessage(),
            ], 500);
        }
    }
}
