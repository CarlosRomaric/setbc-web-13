<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sealed;
use App\Models\MonitoringActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SealedActivityController extends Controller
{
    public function index($sealedId)
    {
        $sealed = Sealed::findOrFail($sealedId);

        return view('backend.sealed-activity.index', compact('sealed'));
    }

    public function activities($sealedId)
    {
        $sealed = Sealed::findOrFail($sealedId);

        // Search for the sealed code in the activity_input JSON field
        // Using JSON_SEARCH to find the code anywhere in the JSON
        // This is MySQL-specific but performant for JSON searches
        $activities = MonitoringActivity::whereRaw(
            "JSON_SEARCH(activity_input, 'one', ?, null, '$') IS NOT NULL",
            [$sealed->code]
        )
        ->with(['user', 'agribusiness'])
        ->orderBy('created_at', 'desc')
        ->paginate(50);

        return response()->json([
            'data' => $activities->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'activity_type' => $activity->activity_type,
                    'status' => $activity->status,
                    'user' => $activity->user ? $activity->user->name : 'N/A',
                    'agribusiness' => $activity->agribusiness ? $activity->agribusiness->raison : 'N/A',
                    'departement' => $activity->departement,
                    'ip_address' => $activity->ip_address,
                    'created_at' => $activity->created_at->format('d/m/Y H:i:s'),
                    'activity_input' => $activity->activity_input,
                    'activity_output' => $activity->activity_output,
                ];
            }),
            'pagination' => [
                'current_page' => $activities->currentPage(),
                'last_page' => $activities->lastPage(),
                'per_page' => $activities->perPage(),
                'total' => $activities->total(),
                'from' => $activities->firstItem(),
                'to' => $activities->lastItem(),
            ]
        ]);
    }
}
