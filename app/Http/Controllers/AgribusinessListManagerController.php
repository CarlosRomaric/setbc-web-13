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

        return response()->json([
            'success' => true,
            'lists' => $lists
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
            'lists.duekoue' => 'required|array',
            'lists.agboville' => 'required|array',
            'lists.soubre' => 'required|array',
        ]);

        $lists = $request->lists;

        // Sort all lists
        sort($lists['duekoue']);
        sort($lists['agboville']);
        sort($lists['soubre']);

        // Sync each group to database
        AgribusinessDelegationMapping::syncGroup('duekoue', $lists['duekoue']);
        AgribusinessDelegationMapping::syncGroup('agboville', $lists['agboville']);
        AgribusinessDelegationMapping::syncGroup('soubre', $lists['soubre']);

        return response()->json([
            'success' => true,
            'message' => 'Agribusiness lists updated successfully!'
        ]);
    }

}
