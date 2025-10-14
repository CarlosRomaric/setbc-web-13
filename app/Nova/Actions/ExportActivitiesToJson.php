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
        $totalRecords = $models->count();

        // Generate filename with timestamp
        $timestamp = now()->format('Y-m-d_His');
        $filename = "monitoring_activities_export_{$timestamp}.json";

        // Get activity IDs for processing
        $activityIds = $models->pluck('id')->toArray();

        // If using queue or large dataset, dispatch to queue
        if ($useQueue || $totalRecords > self::QUEUE_THRESHOLD) {
            dispatch(new \App\Jobs\ExportActivitiesJob(
                $activityIds,
                $filename,
                $includeRelations,
                auth()->user()->email ?? null
            ));

            return Action::message(
                "Export queued! {$totalRecords} activities will be exported. " .
                "The file will be available at /exports/{$filename} when complete. " .
                ($totalRecords > self::QUEUE_THRESHOLD ? "(Auto-queued due to large dataset)" : "")
            );
        }

        // Otherwise, process immediately
        return $this->processExport($activityIds, $filename, $includeRelations, $totalRecords);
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
