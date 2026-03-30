<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Sealed;
use App\Models\Delegation;
use App\Models\Departement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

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

                // Extract the sequential numbers from min/max codes
                $minSeq = $result && $result->min_code ? substr($result->min_code, 6, 6) : '0';
                $maxSeq = $result && $result->max_code ? substr($result->max_code, 6, 6) : '0';

                $sealedRanges[] = [
                    'dept_code' => str_pad($delegation->identifier, 2, '0', STR_PAD_LEFT),
                    'delegation_name' => $delegation->delegation_name,
                    'min_code' => $result->min_code ?? '-',
                    'max_code' => $result->max_code ?? '-',
                    'min_seq' => ltrim($minSeq, '0') ?: '0',
                    'max_seq' => ltrim($maxSeq, '0') ?: '0',
                    'total_count' => (int)($result->total_count ?? 0),
                    'used_count' => (int)($result->used_count ?? 0),
                    'unused_count' => (int)($result->unused_count ?? 0),
                    'usage_percent' => ($result && $result->total_count > 0)
                        ? round(($result->used_count / $result->total_count) * 100, 1)
                        : 0,
                ];

                $totalSealeds += (int)($result->total_count ?? 0);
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

    /**
     * Get all delegations with their department codes
     */
    public function getDelegations()
    {
        $this->authorize('viewDeveloper');

        try {
            $delegations = Delegation::with(['departements' => function ($query) {
                $query->whereNotNull('code_ccc');
            }])->get();

            $result = [];
            foreach ($delegations as $delegation) {
                if ($delegation->departements->isEmpty()) {
                    continue;
                }

                $deptCodes = $delegation->departements->pluck('code_ccc')->filter()->map(function ($code) {
                    return sprintf('%02d', $code);
                })->toArray();

                $result[] = [
                    'identifier' => str_pad($delegation->identifier, 2, '0', STR_PAD_LEFT),
                    'name' => $delegation->delegation_name,
                    'dept_codes' => $deptCodes,
                ];
            }

            // Sort by name
            usort($result, function ($a, $b) {
                return strcmp($a['name'], $b['name']);
            });

            return response()->json([
                'success' => true,
                'delegations' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du chargement des délégations: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Validate sealed creation parameters and check for overlaps
     */
    public function validateSealedCreation(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'delegation' => 'required|string',
            'year' => 'required|string|size:4',
            'start' => 'required|integer|min:1|max:999999',
            'end' => 'required|integer|min:1|max:999999',
        ]);

        try {
            $delegation = Delegation::where('identifier', $request->delegation)->first();
            if (!$delegation) {
                return response()->json([
                    'success' => false,
                    'valid' => false,
                    'message' => 'Délégation non trouvée',
                ]);
            }

            // Get department code
            $departement = $delegation->departements()->whereNotNull('code_ccc')->first();
            if (!$departement) {
                return response()->json([
                    'success' => false,
                    'valid' => false,
                    'message' => 'Aucun code département trouvé pour cette délégation',
                ]);
            }

            $deptCode = sprintf('%02d', $departement->code_ccc);
            $prefix = $deptCode . $request->year;

            $startNumber = (int) $request->start;
            $endNumber = (int) $request->end;

            if ($startNumber > $endNumber) {
                return response()->json([
                    'success' => false,
                    'valid' => false,
                    'message' => 'Le numéro de début doit être inférieur au numéro de fin',
                ]);
            }

            // Check for overlapping sealeds
            $startCode = $prefix . str_pad($startNumber, 6, "0", STR_PAD_LEFT);
            $endCode = $prefix . str_pad($endNumber, 6, "0", STR_PAD_LEFT);

            $existingCount = Sealed::where('code', '>=', $startCode)
                ->where('code', '<=', $endCode)
                ->count();

            if ($existingCount > 0) {
                $existingSamples = Sealed::where('code', '>=', $startCode)
                    ->where('code', '<=', $endCode)
                    ->limit(5)
                    ->pluck('code')
                    ->toArray();

                return response()->json([
                    'success' => true,
                    'valid' => false,
                    'message' => "Il existe déjà {$existingCount} scellé(s) dans cette plage",
                    'overlap_count' => $existingCount,
                    'overlap_samples' => $existingSamples,
                ]);
            }

            $totalToCreate = $endNumber - $startNumber + 1;

            return response()->json([
                'success' => true,
                'valid' => true,
                'message' => 'La plage est disponible',
                'preview' => [
                    'delegation' => $delegation->delegation_name,
                    'dept_code' => $deptCode,
                    'year' => $request->year,
                    'start_code' => $startCode,
                    'end_code' => $endCode,
                    'total' => $totalToCreate,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la validation: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Start sealed creation process
     */
    public function createSealeds(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'delegation' => 'required|string',
            'year' => 'required|string|size:4',
            'start' => 'required|integer|min:1|max:999999',
            'end' => 'required|integer|min:1|max:999999',
        ]);

        try {
            // Generate unique progress key
            $progressKey = 'sealed_creation_' . Str::random(16);

            // Initialize progress
            Cache::put($progressKey, [
                'status' => 'queued',
                'message' => 'Tâche en attente de démarrage...',
                'timestamp' => now()->toIso8601String(),
            ], now()->addHours(1));

            // Run command in background using exec
            $command = sprintf(
                'cd %s && php artisan sealed:create --delegation=%s --year=%s --start=%d --end=%d --progress-key=%s > /dev/null 2>&1 &',
                base_path(),
                escapeshellarg($request->delegation),
                escapeshellarg($request->year),
                (int) $request->start,
                (int) $request->end,
                escapeshellarg($progressKey)
            );

            exec($command);

            return response()->json([
                'success' => true,
                'message' => 'Création des scellés démarrée',
                'progress_key' => $progressKey,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du démarrage de la création: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get creation progress
     */
    public function getCreationProgress(Request $request)
    {
        $this->authorize('viewDeveloper');

        $progressKey = $request->query('key');

        if (!$progressKey) {
            return response()->json([
                'success' => false,
                'message' => 'Clé de progression manquante',
            ], 400);
        }

        $progress = Cache::get($progressKey);

        if (!$progress) {
            return response()->json([
                'success' => false,
                'message' => 'Progression non trouvée',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'progress' => $progress,
        ]);
    }

    /**
     * Get next available sequence for a delegation and year
     */
    public function getNextSequence(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'delegation' => 'required|string',
            'year' => 'required|string|size:4',
        ]);

        try {
            $delegation = Delegation::where('identifier', $request->delegation)->first();
            if (!$delegation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Délégation non trouvée',
                ]);
            }

            // Get department code
            $departement = $delegation->departements()->whereNotNull('code_ccc')->first();
            if (!$departement) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun code département trouvé pour cette délégation',
                ]);
            }

            $deptCode = sprintf('%02d', $departement->code_ccc);
            $prefix = $deptCode . $request->year;

            // Find max existing sequence for this delegation and year
            $maxCode = Sealed::where('code', 'like', $prefix . '%')
                ->orderByDesc('code')
                ->first();

            if ($maxCode) {
                $maxSeq = (int) substr($maxCode->code, 6, 6);
                $nextSeq = $maxSeq + 1;
            } else {
                $nextSeq = 1;
            }

            return response()->json([
                'success' => true,
                'next_sequence' => $nextSeq,
                'dept_code' => $deptCode,
                'prefix' => $prefix,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage(),
            ], 500);
        }
    }
}
