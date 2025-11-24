<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;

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
     * Get current lists from database
     */
    public function getLists()
    {
        $this->authorize('viewDeveloper');

        $lists = AgribusinessDelegationMapping::getAllGrouped();
        $delegations = AgribusinessDelegationMapping::getAllDelegations();

        return response()->json([
            'success' => true,
            'lists' => $lists,
            'delegations' => $delegations
        ]);
    }

    /**
     * Save updated lists to database
     */
    public function saveLists(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'lists' => 'required|array',
        ]);

        $lists = $request->lists;

        // Get all existing delegations
        $existingDelegations = AgribusinessDelegationMapping::getAllDelegations();

        // Sync each group to database
        foreach ($lists as $delegation => $references) {
            if (is_array($references)) {
                sort($references);
                AgribusinessDelegationMapping::syncGroup($delegation, $references);
            }
        }

        // Remove delegations that are no longer in the request (empty delegations)
        foreach ($existingDelegations as $existingDelegation) {
            if (!isset($lists[$existingDelegation]) || empty($lists[$existingDelegation])) {
                AgribusinessDelegationMapping::syncGroup($existingDelegation, []);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Agribusiness lists updated successfully!'
        ]);
    }

}
