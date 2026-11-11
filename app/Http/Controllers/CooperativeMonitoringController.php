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

        // Get users for filter dropdown
        $users = \App\Models\User::where('agribusiness_id', $agribusinessId)
            ->select('id', 'firstname', 'lastname')
            ->orderBy('firstname')
            ->orderBy('lastname')
            ->get();

        return view('cooperative-monitoring.index', [
            'agribusiness' => $agribusiness,
            'users' => $users,
        ]);
    }

    /**
     * Get activities data via API
     *
     * @param Request $request
     * @param int $agribusinessId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getActivities(Request $request, $agribusinessId)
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
            'farmer_id',
            'user_id',
            'device_serial',
            'response_message',
            'json_input_key',
            'json_input_value',
            'json_output_key',
            'json_output_value',
        ]);

        // Build query
        // Filtre direct sur la colonne (indexée), pas de whereHas('user') :
        // voir Agribusiness::monitoringActivities().
        $query = MonitoringActivity::where('agribusiness_id', $agribusinessId)
            ->with(['user:id,firstname,lastname,email']);

        // Apply filters
        $this->applyFilters($query, $filters);

        // Get paginated results
        $perPage = $request->input('per_page', 50);
        $activities = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json($activities);
    }

    /**
     * Export monitoring activities for a cooperative (async via email)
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

        // Validate email
        $request->validate([
            'email' => 'required|email',
        ]);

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
            'json_input_key',
            'json_input_value',
            'json_output_key',
            'json_output_value',
        ]);

        // Add limit to filters
        $filters['limit'] = min($request->input('limit', 50000), 50000);

        // Log the received filters for debugging
        \Log::info('Export Cooperative Activities - Controller', [
            'agribusiness_id' => $agribusinessId,
            'all_request_data' => $request->all(),
            'extracted_filters' => $filters,
            'email' => $request->input('email'),
        ]);

        // Dispatch job to process export in background
        \App\Jobs\ExportCooperativeActivitiesJob::dispatch(
            $agribusinessId,
            $filters,
            $request->input('email'),
            $request->user()->email
        );

        return response()->json([
            'success' => true,
            'message' => 'Export en cours de traitement. Vous recevrez un email à ' . $request->input('email') . ' avec le lien de téléchargement une fois terminé.',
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

        if (!empty($filters['origin'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.origin') = ?", [$filters['origin']]);
        }

        if (!empty($filters['amount_push'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.amount_push') = ?", [$filters['amount_push']]);
        }

        if (!empty($filters['amount_push_value'])) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.amount_push_value') = ?", [$filters['amount_push_value']]);
        }

        // Generic JSON filters for activity_input (SQL Server compatible)
        if (!empty($filters['json_input_key']) && !empty($filters['json_input_value'])) {
            $jsonPath = '$.' . trim($filters['json_input_key'], '.');
            $query->whereRaw("ISNULL(JSON_VALUE(activity_input, '{$jsonPath}'), '') LIKE ?", ['%' . $filters['json_input_value'] . '%']);
        }

        // Generic JSON filters for activity_output (SQL Server compatible)
        if (!empty($filters['json_output_key']) && !empty($filters['json_output_value'])) {
            $jsonPath = '$.' . trim($filters['json_output_key'], '.');
            $query->whereRaw("ISNULL(JSON_VALUE(activity_output, '{$jsonPath}'), '') LIKE ?", ['%' . $filters['json_output_value'] . '%']);
        }
    }
}
