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

        $includeRelations = $request->input('include_relations', 'basic');

        // Get all activities for this cooperative with filters
        $query = MonitoringActivity::whereHas('user', function ($q) use ($agribusinessId) {
            $q->where('agribusiness_id', $agribusinessId);
        });

        // Apply filters
        $this->applyFilters($query, $filters);

        $activityIds = $query->pluck('id')->toArray();

        if (empty($activityIds)) {
            return response()->json(['error' => 'No activities found with the selected filters'], 404);
        }

        // Generate filename
        $timestamp = now()->format('Y-m-d_His');
        $filename = "cooperative_{$agribusiness->reference}_activities_{$timestamp}.json";

        // Write IDs to temp file
        $tempFile = storage_path('app/export_temp_' . uniqid() . '.json');
        file_put_contents($tempFile, json_encode([
            'activity_ids' => $activityIds,
            'include_relations' => $includeRelations,
            'user_email' => $request->user()->email,
            'filename' => $filename,
        ]));

        // Run command in background
        $command = sprintf(
            'php %s monitoring:export-activities --temp-file=%s > /dev/null 2>&1 &',
            base_path('artisan'),
            escapeshellarg($tempFile)
        );

        exec($command);

        return response()->json([
            'success' => true,
            'message' => 'Export started! You will receive an email with the download link when complete.',
            'filename' => $filename,
            'total_records' => count($activityIds),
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
