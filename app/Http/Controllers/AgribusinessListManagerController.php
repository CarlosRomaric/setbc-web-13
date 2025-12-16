<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use App\Models\Delegation;

class AgribusinessListManagerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the agribusiness manager page
     */
    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.agribusiness-manager');
    }

    /**
     * Get all agribusinesses for selection
     */
    public function getAllAgribusinesses()
    {
        $this->authorize('viewDeveloper');

        $agribusinesses = Agribusiness::orderBy('reference')
            ->get(['reference', 'name'])
            ->map(function ($agri) {
                return [
                    'reference' => $agri->reference,
                    'name' => $agri->name
                ];
            });

        return response()->json([
            'success' => true,
            'agribusinesses' => $agribusinesses
        ]);
    }

    /**
     * Get all delegations with their assigned agribusinesses
     */
    public function getLists()
    {
        $this->authorize('viewDeveloper');

        // Get all delegations from delegations table
        $delegations = Delegation::orderBy('delegation_name')
            ->get(['id', 'delegation_name', 'identifier', 'city', 'manager_name'])
            ->map(function ($delegation) {
                $mappings = AgribusinessDelegationMapping::where('delegation_group', $delegation->delegation_name)
                    ->with('sealedRanges')
                    ->get();

                $agribusinesses = $mappings->pluck('agribusiness_reference')->toArray();

                // Get sealed ranges for each agribusiness
                $agribusinessesWithRanges = $mappings->map(function ($mapping) {
                    return [
                        'mapping_id' => $mapping->id,
                        'reference' => $mapping->agribusiness_reference,
                        'sealed_ranges' => $mapping->sealedRanges->map(function ($range) {
                            return [
                                'id' => $range->id,
                                'start_range' => $range->start_range,
                                'end_range' => $range->end_range
                            ];
                        })->toArray()
                    ];
                })->keyBy('reference')->toArray();

                return [
                    'id' => $delegation->id,
                    'name' => $delegation->delegation_name,
                    'identifier' => $delegation->identifier,
                    'city' => $delegation->city,
                    'manager' => $delegation->manager_name,
                    'agribusiness_count' => count($agribusinesses),
                    'agribusinesses' => $agribusinesses,
                    'agribusinesses_with_ranges' => $agribusinessesWithRanges
                ];
            });

        return response()->json([
            'success' => true,
            'delegations' => $delegations
        ]);
    }

    /**
     * Save agribusiness assignments for a delegation
     */
    public function saveLists(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'delegation_name' => 'required|string',
            'agribusinesses' => 'required|array',
        ]);

        $delegationName = $request->delegation_name;
        $agribusinesses = $request->agribusinesses;

        // Sort agribusinesses
        sort($agribusinesses);

        // Sync to database
        AgribusinessDelegationMapping::syncGroup($delegationName, $agribusinesses);

        return response()->json([
            'success' => true,
            'message' => 'Agribusiness assignments updated successfully!'
        ]);
    }

    /**
     * Add a sealed range to an agribusiness delegation mapping
     */
    public function addSealedRange(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'mapping_id' => 'required|exists:agribusiness_delegation_mappings,id',
            'start_range' => 'required|string|max:50',
            'end_range' => 'required|string|max:50',
        ]);

        $range = AgribusinessSealedRange::create([
            'agribusiness_delegation_mapping_id' => $request->mapping_id,
            'start_range' => $request->start_range,
            'end_range' => $request->end_range,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Sealed range added successfully!',
            'range' => [
                'id' => $range->id,
                'start_range' => $range->start_range,
                'end_range' => $range->end_range
            ]
        ]);
    }

    /**
     * Delete a sealed range
     */
    public function deleteSealedRange(Request $request, $id)
    {
        $this->authorize('viewDeveloper');

        $range = AgribusinessSealedRange::findOrFail($id);
        $range->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sealed range deleted successfully!'
        ]);
    }

}
