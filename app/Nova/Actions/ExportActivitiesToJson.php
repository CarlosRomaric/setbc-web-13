<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\MonitoringActivity;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Fields\Select;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Laravel\Nova\Fields\Boolean;

class ExportActivitiesToJson extends Action
{
    use Queueable;

    /**
     * The displayable name of the action.
     *
     * @var string
     */
    public $name = 'Export to JSON';

    /**
     * Disable automatic transactions for SQL Server compatibility
     * Nova's Transaction wrapper causes "New transaction not allowed" errors on SQL Server
     *
     * @var bool
     */
    public $withoutActionEvents = true;

    /**
     * Indicates if the action can be run without any models (standalone).
     * This bypasses Nova's transaction wrapping.
     *
     * @var bool
     */
    public $standalone = false;

    /**
     * Maximum number of records to process in memory at once
     */
    const CHUNK_SIZE = 500;

    /**
     * Threshold for using queue processing
     */
    const QUEUE_THRESHOLD = 1000;

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $includeRelations = $fields->get('include_relations', 'basic');
        $useQueue = $fields->get('use_queue', false);

        // CRITICAL: For SQL Server, we CANNOT call pluck() because we're inside Nova's cursor loop
        // The $models collection is just ONE CHUNK - Nova will call this method multiple times
        // We need to get ALL IDs from the REQUEST before any processing

        // Get IDs from the original request instead of from models
        $request = request();
        $resourceIds = $request->input('resources');

        if (empty($resourceIds)) {
            return Action::danger('No resources selected');
        }

        // IDs are comma-separated in the request
        $activityIds = is_array($resourceIds) ? $resourceIds : explode(',', $resourceIds);
        $totalRecords = count($activityIds);

        // Generate filename with timestamp
        $timestamp = now()->format('Y-m-d_His');
        $filename = "monitoring_activities_export_{$timestamp}.json";

        // Check if using SQL Server
        $isSqlServer = \DB::connection()->getDriverName() === 'sqlsrv';

        // CRITICAL: For SQL Server, run export via Artisan command to escape Nova's Transaction::run()
        // Nova 3.x wraps ALL synchronous actions in DB::beginTransaction() at line nova/src/Actions/DispatchAction.php:41
        // We CANNOT use Cache (might use DB), so write directly to a temp file
        if ($isSqlServer && $totalRecords > 10) {
            // Write IDs to a temporary file to avoid command line length limit AND avoid database
            $tempFile = storage_path('app/export_temp_' . uniqid() . '.json');
            file_put_contents($tempFile, json_encode([
                'activity_ids' => $activityIds,
                'include_relations' => $includeRelations,
                'user_email' => auth()->user()->email ?? null,
                'filename' => $filename,
            ]));

            // Run command in background using exec
            $command = sprintf(
                'php %s monitoring:export-activities --temp-file=%s > /dev/null 2>&1 &',
                base_path('artisan'),
                escapeshellarg($tempFile)
            );

            exec($command);

            return Action::message(
                "Export started! {$totalRecords} activities will be exported in the background. " .
                (auth()->user()->email
                    ? "You will receive an email with the download link at " . auth()->user()->email . " when complete."
                    : "The file will be available at /public/exports/{$filename} when complete.")
            );
        }

        // For large datasets or user-requested queue, use async queue
        if ($useQueue || $totalRecords > self::QUEUE_THRESHOLD) {
            dispatch(new \App\Jobs\ExportActivitiesJob(
                $activityIds,
                $filename,
                $includeRelations,
                auth()->user()->email ?? null
            ));

            $reason = $totalRecords > self::QUEUE_THRESHOLD
                ? "(Auto-queued: large dataset)"
                : "";

            return Action::message(
                "Export queued! {$totalRecords} activities will be exported. " .
                "The file will be available at /exports/{$filename} when complete. " .
                $reason
            );
        }

        // For small datasets on SQL Server (<=50 records), try direct export
        if ($isSqlServer) {
            return $this->processExportSqlServer($activityIds, $filename, $includeRelations, $totalRecords);
        }

        // Otherwise, process immediately (small datasets on non-SQL Server)
        return $this->processExport($activityIds, $filename, $includeRelations, $totalRecords);
    }

    /**
     * Process export for SQL Server using a dedicated connection
     * This avoids transaction conflicts with Nova's internal transactions
     *
     * @param array $activityIds
     * @param string $filename
     * @param string $includeRelations
     * @param int $totalRecords
     * @return mixed
     */
    protected function processExportSqlServer(array $activityIds, string $filename, string $includeRelations, int $totalRecords)
    {
        $publicPath = public_path("exports/{$filename}");

        // Ensure exports directory exists
        if (!file_exists(public_path('exports'))) {
            mkdir(public_path('exports'), 0755, true);
        }

        try {
            // Use a separate connection for export to avoid transaction conflicts
            // This doesn't affect the main application connection
            $this->writeJsonFileWithSeparateConnection($publicPath, $activityIds, $includeRelations, $totalRecords);

            // Also save to storage as backup
            $path = "exports/{$filename}";
            Storage::put($path, file_get_contents($publicPath));

            return Action::download(
                url("exports/{$filename}"),
                $filename
            );

        } catch (\Exception $e) {
            return Action::danger('Export failed: ' . $e->getMessage());
        }
    }

    /**
     * Write JSON file using a separate database connection
     * This prevents interference with the main connection and Nova's transactions
     *
     * @param string $filePath
     * @param array $activityIds
     * @param string $includeRelations
     * @param int $totalRecords
     * @return void
     */
    protected function writeJsonFileWithSeparateConnection(string $filePath, array $activityIds, string $includeRelations, int $totalRecords)
    {
        // Create a separate connection config for export
        // This ensures isolation from Nova's transaction context
        $connectionName = 'export_connection_' . uniqid();

        // Copy the default connection config
        $defaultConnection = config('database.default');
        $connectionConfig = config("database.connections.{$defaultConnection}");

        // Add the new connection temporarily
        config(["database.connections.{$connectionName}" => $connectionConfig]);

        $fileHandle = fopen($filePath, 'w');

        if ($fileHandle === false) {
            throw new \Exception('Failed to create export file.');
        }

        try {
            // Write JSON header
            fwrite($fileHandle, "{\n");
            fwrite($fileHandle, "  \"exported_at\": " . json_encode(now()->toISOString()) . ",\n");
            fwrite($fileHandle, "  \"total_records\": " . $totalRecords . ",\n");
            fwrite($fileHandle, "  \"export_type\": " . json_encode($includeRelations) . ",\n");
            fwrite($fileHandle, "  \"activities\": [\n");

            // Process activities in chunks to avoid memory issues
            $processedCount = 0;
            $chunks = array_chunk($activityIds, self::CHUNK_SIZE);

            foreach ($chunks as $chunkIndex => $chunkIds) {
                // Use the separate connection for queries
                $query = \DB::connection($connectionName)->table('monitoring_activities')
                    ->whereIn('id', $chunkIds);

                $activities = $query->get();

                // If we need relations, fetch them separately
                $usersData = [];
                $agribusinessesData = [];

                if ($includeRelations !== 'basic' && $activities->isNotEmpty()) {
                    $userIds = $activities->pluck('user_id')->filter()->unique()->toArray();
                    $agribusinessIds = $activities->pluck('agribusiness_id')->filter()->unique()->toArray();

                    if (!empty($userIds)) {
                        $usersData = \DB::connection($connectionName)->table('users')
                            ->whereIn('id', $userIds)
                            ->select('id', 'name', 'email')
                            ->get()
                            ->keyBy('id')
                            ->toArray();
                    }

                    if (!empty($agribusinessIds)) {
                        $agribusinessesData = \DB::connection($connectionName)->table('agribusinesses')
                            ->whereIn('id', $agribusinessIds)
                            ->select('id', 'name', 'reference')
                            ->get()
                            ->keyBy('id')
                            ->toArray();
                    }
                }

                foreach ($activities as $activity) {
                    // Transform raw data to array format
                    $data = [
                        'id' => $activity->id,
                        'activity_type' => $activity->activity_type,
                        'status' => $activity->status,
                        'activity_input' => json_decode($activity->activity_input, true) ?? [],
                        'activity_output' => json_decode($activity->activity_output, true) ?? [],
                        'departement' => $activity->departement,
                        'ip_address' => $activity->ip_address,
                        'user_agent' => $activity->user_agent,
                        'created_at' => $activity->created_at,
                        'updated_at' => $activity->updated_at,
                    ];

                    // Add relations if requested
                    if ($includeRelations !== 'basic') {
                        if ($activity->user_id && isset($usersData[$activity->user_id])) {
                            $user = $usersData[$activity->user_id];
                            $data['user'] = [
                                'id' => $user->id,
                                'name' => $user->name,
                                'email' => $user->email,
                            ];
                        }

                        if ($activity->agribusiness_id && isset($agribusinessesData[$activity->agribusiness_id])) {
                            $agribusiness = $agribusinessesData[$activity->agribusiness_id];
                            $data['agribusiness'] = [
                                'id' => $agribusiness->id,
                                'name' => $agribusiness->name,
                                'reference' => $agribusiness->reference ?? null,
                            ];
                        }

                        // For full export with purchases, we need to use the main connection
                        // since we need to hydrate the model and use its methods
                        if ($includeRelations === 'full') {
                            $model = MonitoringActivity::find($activity->id);
                            $purchase = $model ? $model->findPurchase() : null;

                            if ($purchase) {
                                $data['related_purchase'] = [
                                    'id' => $purchase->id,
                                    'reference' => $purchase->reference,
                                    'reference_synchro' => $purchase->reference_synchro,
                                    'amount' => $purchase->amount,
                                    'status' => $purchase->status ?? null,
                                ];
                            }
                        }
                    }

                    // Convert to JSON
                    $jsonLine = json_encode($data, JSON_UNESCAPED_UNICODE);

                    // Add comma if not the last record
                    $processedCount++;
                    if ($processedCount < $totalRecords) {
                        $jsonLine .= ',';
                    }

                    // Write with proper indentation
                    fwrite($fileHandle, "    " . $jsonLine . "\n");
                }

                // Free memory after each chunk
                unset($activities, $usersData, $agribusinessesData);

                // Allow garbage collection
                if (function_exists('gc_collect_cycles')) {
                    gc_collect_cycles();
                }
            }

            // Write JSON footer
            fwrite($fileHandle, "  ]\n");
            fwrite($fileHandle, "}\n");

        } finally {
            fclose($fileHandle);

            // Clean up: purge the temporary connection
            \DB::purge($connectionName);
        }
    }

    /**
     * Process the export immediately (for small datasets)
     *
     * @param array $activityIds
     * @param string $filename
     * @param string $includeRelations
     * @param int $totalRecords
     * @return mixed
     */
    protected function processExport(array $activityIds, string $filename, string $includeRelations, int $totalRecords)
    {
        $publicPath = public_path("exports/{$filename}");

        // Ensure exports directory exists
        if (!file_exists(public_path('exports'))) {
            mkdir(public_path('exports'), 0755, true);
        }

        try {
            $this->writeJsonFile($publicPath, $activityIds, $includeRelations, $totalRecords);

            // Also save to storage as backup
            $path = "exports/{$filename}";
            Storage::put($path, file_get_contents($publicPath));

            return Action::download(
                url("exports/{$filename}"),
                $filename
            );

        } catch (\Exception $e) {
            return Action::danger('Export failed: ' . $e->getMessage());
        }
    }

    /**
     * Write JSON file with chunked processing
     * Optimized for SQL Server to avoid transaction conflicts
     *
     * @param string $filePath
     * @param array $activityIds
     * @param string $includeRelations
     * @param int $totalRecords
     * @return void
     */
    public function writeJsonFile(string $filePath, array $activityIds, string $includeRelations, int $totalRecords)
    {
        $fileHandle = fopen($filePath, 'w');

        if ($fileHandle === false) {
            throw new \Exception('Failed to create export file.');
        }

        try {
            // Write JSON header
            fwrite($fileHandle, "{\n");
            fwrite($fileHandle, "  \"exported_at\": " . json_encode(now()->toISOString()) . ",\n");
            fwrite($fileHandle, "  \"total_records\": " . $totalRecords . ",\n");
            fwrite($fileHandle, "  \"export_type\": " . json_encode($includeRelations) . ",\n");
            fwrite($fileHandle, "  \"activities\": [\n");

            // Process activities in chunks to avoid memory issues
            $processedCount = 0;
            $chunks = array_chunk($activityIds, self::CHUNK_SIZE);

            foreach ($chunks as $chunkIndex => $chunkIds) {
                // For SQL Server compatibility: Use separate queries without transactions
                // This prevents "New transaction is not allowed" errors with MARS

                // Use query builder with cursor() for memory efficiency and no transaction locks
                $query = \DB::table('monitoring_activities')
                    ->whereIn('id', $chunkIds);

                $activities = $query->get();

                // If we need relations, fetch them separately to avoid transaction issues
                $usersData = [];
                $agribusinessesData = [];

                if ($includeRelations !== 'basic' && $activities->isNotEmpty()) {
                    $userIds = $activities->pluck('user_id')->filter()->unique()->toArray();
                    $agribusinessIds = $activities->pluck('agribusiness_id')->filter()->unique()->toArray();

                    if (!empty($userIds)) {
                        $usersData = \DB::table('users')
                            ->whereIn('id', $userIds)
                            ->select('id', 'name', 'email')
                            ->get()
                            ->keyBy('id')
                            ->toArray();
                    }

                    if (!empty($agribusinessIds)) {
                        $agribusinessesData = \DB::table('agribusinesses')
                            ->whereIn('id', $agribusinessIds)
                            ->select('id', 'name', 'reference')
                            ->get()
                            ->keyBy('id')
                            ->toArray();
                    }
                }

                foreach ($activities as $activity) {
                    // Transform raw data to array format
                    $data = [
                        'id' => $activity->id,
                        'activity_type' => $activity->activity_type,
                        'status' => $activity->status,
                        'activity_input' => json_decode($activity->activity_input, true) ?? [],
                        'activity_output' => json_decode($activity->activity_output, true) ?? [],
                        'departement' => $activity->departement,
                        'ip_address' => $activity->ip_address,
                        'user_agent' => $activity->user_agent,
                        'created_at' => $activity->created_at,
                        'updated_at' => $activity->updated_at,
                    ];

                    // Add relations if requested
                    if ($includeRelations !== 'basic') {
                        if ($activity->user_id && isset($usersData[$activity->user_id])) {
                            $user = $usersData[$activity->user_id];
                            $data['user'] = [
                                'id' => $user->id,
                                'name' => $user->name,
                                'email' => $user->email,
                            ];
                        }

                        if ($activity->agribusiness_id && isset($agribusinessesData[$activity->agribusiness_id])) {
                            $agribusiness = $agribusinessesData[$activity->agribusiness_id];
                            $data['agribusiness'] = [
                                'id' => $agribusiness->id,
                                'name' => $agribusiness->name,
                                'reference' => $agribusiness->reference ?? null,
                            ];
                        }

                        // For full export with purchases, we need to hydrate the model
                        if ($includeRelations === 'full') {
                            $model = MonitoringActivity::find($activity->id);
                            $purchase = $model ? $model->findPurchase() : null;

                            if ($purchase) {
                                $data['related_purchase'] = [
                                    'id' => $purchase->id,
                                    'reference' => $purchase->reference,
                                    'reference_synchro' => $purchase->reference_synchro,
                                    'amount' => $purchase->amount,
                                    'status' => $purchase->status ?? null,
                                ];
                            }
                        }
                    }

                    // Convert to JSON
                    $jsonLine = json_encode($data, JSON_UNESCAPED_UNICODE);

                    // Add comma if not the last record
                    $processedCount++;
                    if ($processedCount < $totalRecords) {
                        $jsonLine .= ',';
                    }

                    // Write with proper indentation
                    fwrite($fileHandle, "    " . $jsonLine . "\n");
                }

                // Free memory after each chunk
                unset($activities, $usersData, $agribusinessesData);

                // Allow garbage collection
                if (function_exists('gc_collect_cycles')) {
                    gc_collect_cycles();
                }
            }

            // Write JSON footer
            fwrite($fileHandle, "  ]\n");
            fwrite($fileHandle, "}\n");

        } finally {
            fclose($fileHandle);
        }
    }

    /**
     * Transform a single activity into export format
     *
     * @param MonitoringActivity $activity
     * @param string $includeRelations
     * @return array
     */
    protected function transformActivity(MonitoringActivity $activity, string $includeRelations): array
    {
        $data = [
            'id' => $activity->id,
            'activity_type' => $activity->activity_type,
            'status' => $activity->status,
            'activity_input' => $activity->activity_input,
            'activity_output' => $activity->activity_output,
            'departement' => $activity->departement,
            'ip_address' => $activity->ip_address,
            'user_agent' => $activity->user_agent,
            'created_at' => $activity->created_at?->toISOString(),
            'updated_at' => $activity->updated_at?->toISOString(),
        ];

        // Add related data based on selection
        if ($includeRelations !== 'basic') {
            if ($activity->user) {
                $data['user'] = [
                    'id' => $activity->user->id,
                    'name' => $activity->user->name,
                    'email' => $activity->user->email,
                ];
            }

            if ($activity->agribusiness) {
                $data['agribusiness'] = [
                    'id' => $activity->agribusiness->id,
                    'name' => $activity->agribusiness->name,
                    'reference' => $activity->agribusiness->reference ?? null,
                ];
            }

            if ($includeRelations === 'full') {
                // Include related purchase if available
                $purchase = $activity->findPurchase();
                if ($purchase) {
                    $data['related_purchase'] = [
                        'id' => $purchase->id,
                        'reference' => $purchase->reference,
                        'reference_synchro' => $purchase->reference_synchro,
                        'amount' => $purchase->amount,
                        'status' => $purchase->status ?? null,
                    ];
                }
            }
        }

        return $data;
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Select::make('Include Relations', 'include_relations')
                ->options([
                    'basic' => 'Basic (Activity data only)',
                    'with_relations' => 'With Relations (User & Agribusiness)',
                    'full' => 'Full (All related data including Purchases)',
                ])
                ->default('basic')
                ->help('Choose how much related data to include in the export')
                ->rules('required'),

            Boolean::make('Process in Queue', 'use_queue')
                ->help('For large exports, process in background and notify via email when complete')
                ->default(false),
        ];
    }
}
