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
use App\Nova\Actions\ExportActivitiesToJson;

class ExportActivitiesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $activityIds;
    protected $filename;
    protected $includeRelations;
    protected $userEmail;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 3600; // 1 hour

    /**
     * Create a new job instance.
     *
     * @param array $activityIds
     * @param string $filename
     * @param string $includeRelations
     * @param string|null $userEmail
     */
    public function __construct(array $activityIds, string $filename, string $includeRelations, ?string $userEmail = null)
    {
        $this->activityIds = $activityIds;
        $this->filename = $filename;
        $this->includeRelations = $includeRelations;
        $this->userEmail = $userEmail;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            $publicPath = public_path("exports/{$this->filename}");

            // Ensure exports directory exists
            if (!file_exists(public_path('exports'))) {
                mkdir(public_path('exports'), 0755, true);
            }

            // Use the same export logic from the action
            $action = new ExportActivitiesToJson();
            $action->writeJsonFile(
                $publicPath,
                $this->activityIds,
                $this->includeRelations,
                count($this->activityIds)
            );

            // Save to storage as backup
            $path = "exports/{$this->filename}";
            Storage::put($path, file_get_contents($publicPath));

            // Send email notification if email is provided
            if ($this->userEmail) {
                $this->sendNotificationEmail();
            }

        } catch (\Exception $e) {
            // Log error
            \Log::error('Export Activities Job Failed', [
                'filename' => $this->filename,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Send failure email if email is provided
            if ($this->userEmail) {
                $this->sendFailureEmail($e->getMessage());
            }

            throw $e;
        }
    }

    /**
     * Send success notification email
     *
     * @return void
     */
    protected function sendNotificationEmail()
    {
        $downloadUrl = url("exports/{$this->filename}");
        $totalRecords = count($this->activityIds);

        Mail::send('emails.export-complete', [
            'filename' => $this->filename,
            'downloadUrl' => $downloadUrl,
            'totalRecords' => $totalRecords,
            'exportType' => $this->includeRelations,
        ], function ($message) {
            $message->to($this->userEmail)
                    ->subject('Monitoring Activities Export Complete');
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
        Mail::send('emails.export-failed', [
            'filename' => $this->filename,
            'errorMessage' => $errorMessage,
            'totalRecords' => count($this->activityIds),
        ], function ($message) {
            $message->to($this->userEmail)
                    ->subject('Monitoring Activities Export Failed');
        });
    }
}
