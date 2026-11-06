<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use App\Models\MonitoringActivity;
use App\Models\Agribusiness;

class ExportCooperativeActivitiesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $agribusinessId;
    protected $filters;
    protected $userEmail;
    protected $exportedBy;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 3600; // 1 hour

    /**
     * Create a new job instance.
     *
     * @param string $agribusinessId
     * @param array $filters
     * @param string $userEmail
     * @param string $exportedBy
     */
    public function __construct(string $agribusinessId, array $filters, string $userEmail, string $exportedBy)
    {
        $this->agribusinessId = $agribusinessId;
        $this->filters = $filters;
        $this->userEmail = $userEmail;
        $this->exportedBy = $exportedBy;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            $agribusiness = Agribusiness::findOrFail($this->agribusinessId);

            // Log filters for debugging
            \Log::info('Export Cooperative Activities - Filters Applied', [
                'agribusiness_id' => $this->agribusinessId,
                'agribusiness_name' => $agribusiness->name,
                'filters' => $this->filters,
                'email' => $this->userEmail,
            ]);

            // Build query with filters
            // Filtre direct sur la colonne (indexée), pas de whereHas('user') :
            // voir Agribusiness::monitoringActivities().
            $query = MonitoringActivity::where('agribusiness_id', $this->agribusinessId)
                ->with(['user:id,firstname,lastname,email']);

            // Apply filters
            $this->applyFilters($query, $this->filters);

            // Get count and activities
            $totalCount = $query->count();

            \Log::info('Export Cooperative Activities - Query Results', [
                'total_count' => $totalCount,
                'agribusiness_id' => $this->agribusinessId,
            ]);

            if ($totalCount === 0) {
                $this->sendNoDataEmail($agribusiness);
                return;
            }

            // Limit export to prevent memory issues (max 50,000 records)
            $limit = min($this->filters['limit'] ?? 50000, 50000);
            $activities = $query->orderBy('created_at', 'desc')->limit($limit)->get();

            // Generate filename
            $timestamp = now()->format('Y-m-d_His');
            $filename = "cooperative_{$agribusiness->reference}_activities_{$timestamp}.json";
            $publicPath = public_path("exports/{$filename}");

            // Ensure exports directory exists
            if (!file_exists(public_path('exports'))) {
                mkdir(public_path('exports'), 0755, true);
            }

            // Prepare and write export data
            $exportData = [
                'cooperative' => [
                    'id' => $agribusiness->id,
                    'name' => $agribusiness->name,
                    'reference' => $agribusiness->reference,
                ],
                'export_info' => [
                    'exported_at' => now()->toISOString(),
                    'exported_by' => $this->exportedBy,
                    'total_matching_records' => $totalCount,
                    'exported_records' => $activities->count(),
                    'limit_applied' => $activities->count() < $totalCount,
                    'filters' => array_filter($this->filters), // Remove empty filters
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

            // Write JSON file
            $jsonContent = json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            file_put_contents($publicPath, $jsonContent);

            // Save to storage as backup
            $path = "exports/{$filename}";
            Storage::put($path, $jsonContent);

            // Send success email
            $this->sendSuccessEmail($agribusiness, $filename, $totalCount, $activities->count());

        } catch (\Exception $e) {
            // Log error
            \Log::error('Export Cooperative Activities Job Failed', [
                'agribusiness_id' => $this->agribusinessId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Send failure email
            $this->sendFailureEmail($e->getMessage());

            throw $e;
        }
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
            // SQL Server: Use ISNULL to handle paths that don't exist
            $query->whereRaw("ISNULL(JSON_VALUE(activity_input, '{$jsonPath}'), '') LIKE ?", ['%' . $filters['json_input_value'] . '%']);
        }

        // Generic JSON filters for activity_output (SQL Server compatible)
        if (!empty($filters['json_output_key']) && !empty($filters['json_output_value'])) {
            $jsonPath = '$.' . trim($filters['json_output_key'], '.');
            // SQL Server: Use ISNULL to handle paths that don't exist
            $query->whereRaw("ISNULL(JSON_VALUE(activity_output, '{$jsonPath}'), '') LIKE ?", ['%' . $filters['json_output_value'] . '%']);
        }
    }

    /**
     * Send success notification email
     *
     * @param Agribusiness $agribusiness
     * @param string $filename
     * @param int $totalRecords
     * @param int $exportedRecords
     * @return void
     */
    protected function sendSuccessEmail($agribusiness, $filename, $totalRecords, $exportedRecords)
    {
        $downloadUrl = url("exports/{$filename}");

        Mail::send('emails.export-complete', [
            'filename' => $filename,
            'downloadUrl' => $downloadUrl,
            'totalRecords' => $exportedRecords, // Use exported records for display
            'exportType' => 'cooperative_monitoring_activities',
            'cooperative' => $agribusiness->name,
            'cooperativeReference' => $agribusiness->reference,
        ], function ($message) {
            $message->to($this->userEmail)
                    ->subject('SNT | Export des activités de monitoring terminé');
        });
    }

    /**
     * Send failure notification email
     *
     * @param string $errorMessage
     * @return void
     */
    protected function sendFailureEmail(string $errorMessage)
    {
        $agribusiness = Agribusiness::find($this->agribusinessId);

        Mail::send('emails.export-failed', [
            'errorMessage' => $errorMessage,
            'exportType' => 'cooperative_monitoring_activities',
            'filename' => 'N/A',
            'totalRecords' => 0,
            'cooperative' => $agribusiness ? $agribusiness->name : 'Unknown',
        ], function ($message) {
            $message->to($this->userEmail)
                    ->subject('SNT | Échec de l\'export des activités de monitoring');
        });
    }

    /**
     * Send email when no data found
     *
     * @param Agribusiness $agribusiness
     * @return void
     */
    protected function sendNoDataEmail($agribusiness)
    {
        Mail::raw(
            "Bonjour,\n\n" .
            "Aucune activité de monitoring n'a été trouvée pour la coopérative {$agribusiness->name} ({$agribusiness->reference}) " .
            "avec les filtres sélectionnés.\n\n" .
            "Veuillez vérifier vos critères de filtrage et réessayer.\n\n" .
            "Cordialement,\n" .
            "L'équipe SNT",
            function ($message) use ($agribusiness) {
                $message->to($this->userEmail)
                        ->subject('SNT | Aucune donnée à exporter');
            }
        );
    }
}
