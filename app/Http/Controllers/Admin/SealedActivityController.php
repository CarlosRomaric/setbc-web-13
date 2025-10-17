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
        // Using SQL Server's STRING_ESCAPE and LIKE to search within JSON
        // This searches for the sealed code anywhere in the JSON structure
        $searchTerm = '%' . $sealed->code . '%';

        $activities = MonitoringActivity::whereRaw(
            "CAST(activity_input AS NVARCHAR(MAX)) LIKE ?",
            [$searchTerm]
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
                    'created_at' => is_string($activity->created_at)
                        ? $activity->created_at
                        : $activity->created_at->format('d/m/Y H:i:s'),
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
