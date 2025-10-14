<?php

namespace App\Http\Controllers;

use App\Models\Agribusiness;
use App\Models\MonitoringActivity;
use Illuminate\Http\Request;

class CooperativeMonitoringController extends Controller
{
    /**
     * Display monitoring activities for a specific cooperative
     *
     * @param Request $request
     * @param int $agribusinessId
     * @return \Illuminate\View\View
     */
    public function index(Request $request, $agribusinessId)
    {
        // Check if user has DEVELOPER role
        if (!$request->user()->hasRole('DEVELOPER')) {
            abort(403, 'Access denied. DEVELOPER role required.');
        }

        $agribusiness = Agribusiness::findOrFail($agribusinessId);

        return view('cooperative-monitoring.index', [
            'agribusiness' => $agribusiness,
        ]);
    }

    /**
     * Export monitoring activities for a cooperative
     *
     * @param Request $request
     * @param int $agribusinessId
     * @return \Illuminate\Http\Response
     */
    public function export(Request $request, $agribusinessId)
    {
        // Check if user has DEVELOPER role
        if (!$request->user()->hasRole('DEVELOPER')) {
            abort(403, 'Access denied. DEVELOPER role required.');
        }

        $agribusiness = Agribusiness::findOrFail($agribusinessId);

        // Get filters from request
        $filters = $request->only([
            'activity_type',
            'status',
            'departement',
            'date_from',
            'date_to',
            'path',
            'sealed_number',
            'method',
            'origin',
            'farmer_id',
            'user_id',
            'device_serial',
            'amount_push',
            'amount_push_value',
            'response_message',
        ]);

        // Get all activities for this cooperative with filters
        $query = MonitoringActivity::whereHas('user', function ($q) use ($agribusinessId) {
            $q->where('agribusiness_id', $agribusinessId);
        })->with(['user:id,firstname,lastname,email']);

        // Apply filters
        $this->applyFilters($query, $filters);

        // Get count first for better performance
        $totalCount = $query->count();

        if ($totalCount === 0) {
            return response()->json(['error' => 'No activities found with the selected filters'], 404);
        }

        // Limit export to prevent memory issues (max 10,000 records)
        $limit = min($request->input('limit', 10000), 10000);
        $activities = $query->orderBy('created_at', 'desc')->limit($limit)->get();

        // Generate filename
        $timestamp = now()->format('Y-m-d_His');
        $filename = "cooperative_{$agribusiness->reference}_activities_{$timestamp}.json";

        // Prepare export data
        $exportData = [
            'cooperative' => [
                'id' => $agribusiness->id,
                'name' => $agribusiness->name,
                'reference' => $agribusiness->reference,
            ],
            'export_info' => [
                'exported_at' => now()->toISOString(),
                'exported_by' => $request->user()->email,
                'total_matching_records' => $totalCount,
                'exported_records' => $activities->count(),
                'limit_applied' => $activities->count() < $totalCount,
                'filters' => array_filter($filters), // Remove empty filters
            ],
            'activities' => $activities->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'activity_type' => $activity->activity_type,
                    'status' => $activity->status,
                    'departement' => $activity->departement,
                    'user' => $activity->user ? [
                        'id' => $activity->user->id,
                        'name' => $activity->user->name,
                        'email' => $activity->user->email,
                    ] : null,
                    'activity_input' => $activity->activity_input,
                    'activity_output' => $activity->activity_output,
                    'created_at' => $activity->created_at->toISOString(),
                    'updated_at' => $activity->updated_at->toISOString(),
                ];
            }),
        ];

        // Return JSON file as download
        return response()->json($exportData, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Apply filters to the query
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param array $filters
     * @return void
     */
    protected function applyFilters($query, $filters)
    {
        if (!empty($filters['activity_type'])) {
            $query->where('activity_type', $filters['activity_type']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['departement'])) {
            $query->where('departement', $filters['departement']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // JSON field filters
        if (!empty($filters['path'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.path') LIKE ?", ['%' . $filters['path'] . '%']);
        }

        if (!empty($filters['method'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.method') = ?", [$filters['method']]);
        }

        if (!empty($filters['sealed_number'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.sealed_number') = ?", [$filters['sealed_number']]);
        }

        if (!empty($filters['farmer_id'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.farmer_id') = ?", [$filters['farmer_id']]);
        }

        if (!empty($filters['device_serial'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.device_serial') = ?", [$filters['device_serial']]);
        }

        if (!empty($filters['response_message'])) {
            $query->whereRaw("JSON_VALUE(activity_output, '$.message') LIKE ?", ['%' . $filters['response_message'] . '%']);
        }
    }
}
