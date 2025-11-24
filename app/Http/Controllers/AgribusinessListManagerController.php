<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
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
                $agribusinesses = AgribusinessDelegationMapping::where('delegation_group', $delegation->delegation_name)
                    ->pluck('agribusiness_reference')
                    ->toArray();

                return [
                    'id' => $delegation->id,
                    'name' => $delegation->delegation_name,
                    'identifier' => $delegation->identifier,
                    'city' => $delegation->city,
                    'manager' => $delegation->manager_name,
                    'agribusiness_count' => count($agribusinesses),
                    'agribusinesses' => $agribusinesses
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

}
