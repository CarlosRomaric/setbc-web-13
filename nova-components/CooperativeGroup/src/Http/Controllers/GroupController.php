<?php

namespace Setbc\CooperativeGroup\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Setbc\CooperativeGroup\Services\CooperativeGroupService;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Agribusiness;

class GroupController extends Controller
{
    private CooperativeGroupService $groupService;

    public function __construct(CooperativeGroupService $groupService)
    {
        $this->groupService = $groupService;
    }

    /**
     * Get all groups
     */
    public function index(): JsonResponse
    {
        $groups = $this->groupService->getAllGroups();
        return response()->json(['groups' => $groups]);
    }

    /**
     * Create a new group
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        $groupId = $this->groupService->createGroup(
            $request->name,
            $request->description ?? '',
            $request->metadata ?? []
        );

        return response()->json([
            'success' => true,
            'message' => 'Groupe créé avec succès',
            'group_id' => $groupId
        ]);
    }

    /**
     * Get a specific group
     */
    public function show(string $groupId): JsonResponse
    {
        $group = $this->groupService->getGroup($groupId);
        
        if (!$group) {
            return response()->json(['error' => 'Groupe non trouvé'], 404);
        }

        return response()->json(['group' => $group]);
    }

    /**
     * Delete a group
     */
    public function destroy(string $groupId): JsonResponse
    {
        $success = $this->groupService->deleteGroup($groupId);
        
        if (!$success) {
            return response()->json(['error' => 'Erreur lors de la suppression'], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Groupe supprimé avec succès'
        ]);
    }

    /**
     * Upload Excel file with cooperative references
     */
    public function uploadCooperatives(Request $request, string $groupId): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240', // 10MB max
        ]);

        $group = $this->groupService->getGroup($groupId);
        if (!$group) {
            return response()->json(['error' => 'Groupe non trouvé'], 404);
        }

        try {
            $file = $request->file('file');
            $cooperativeIds = [];
            $errors = [];
            $addedCount = 0;

            // Read Excel file
            $data = Excel::toArray([], $file)[0]; // Get first sheet
            
            foreach ($data as $index => $row) {
                // Skip header row
                if ($index === 0) {
                    continue;
                }

                // Assuming first column contains cooperative reference (code or ID)
                $reference = trim($row[0] ?? '');
                
                if (empty($reference)) {
                    continue;
                }

                // Try to find cooperative by reference or ID
                $cooperative = Agribusiness::where('reference', $reference)
                    ->orWhere('id', $reference)
                    ->first();

                if ($cooperative) {
                    $cooperativeIds[] = $cooperative->id;
                    $addedCount++;
                } else {
                    $errors[] = "Ligne " . ($index + 1) . ": Coopérative '{$reference}' non trouvée";
                }
            }

            // Add cooperatives to group
            if (!empty($cooperativeIds)) {
                $this->groupService->addCooperativesToGroup($groupId, $cooperativeIds);
            }

            return response()->json([
                'success' => true,
                'message' => "{$addedCount} coopératives ajoutées au groupe",
                'added_count' => $addedCount,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Erreur lors du traitement du fichier: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add cooperatives manually to group
     */
    public function addCooperatives(Request $request, string $groupId): JsonResponse
    {
        $request->validate([
            'cooperative_ids' => 'required|array',
            'cooperative_ids.*' => 'exists:agribusinesses,id',
        ]);

        $success = $this->groupService->addCooperativesToGroup(
            $groupId,
            $request->cooperative_ids
        );

        if (!$success) {
            return response()->json(['error' => 'Groupe non trouvé'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Coopératives ajoutées avec succès'
        ]);
    }

    /**
     * Remove cooperatives from group
     */
    public function removeCooperatives(Request $request, string $groupId): JsonResponse
    {
        $request->validate([
            'cooperative_ids' => 'required|array',
            'cooperative_ids.*' => 'integer',
        ]);

        $success = $this->groupService->removeCooperativesFromGroup(
            $groupId,
            $request->cooperative_ids
        );

        if (!$success) {
            return response()->json(['error' => 'Groupe non trouvé'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Coopératives supprimées du groupe'
        ]);
    }

    /**
     * Get group analytics
     */
    public function analytics(Request $request, string $groupId): JsonResponse
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        
        $analytics = $this->groupService->getGroupAnalytics($groupId, $fromDate, $toDate);
        
        return response()->json(['analytics' => $analytics]);
    }

    /**
     * Get cash payments total for a group
     */
    public function cashPayments(Request $request, string $groupId): JsonResponse
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        
        $totalCashPayments = $this->groupService->calculateCashPayments($groupId, $fromDate, $toDate);
        
        return response()->json(['total_cash_payments' => $totalCashPayments]);
    }

    /**
     * Get available cooperatives (for adding to groups)
     */
    public function availableCooperatives(): JsonResponse
    {
        $cooperatives = Agribusiness::select('id', 'name', 'reference', 'delegation_id')
            ->with('delegation:id,delegation_name')
            ->orderBy('name')
            ->get();

        return response()->json(['cooperatives' => $cooperatives]);
    }
}