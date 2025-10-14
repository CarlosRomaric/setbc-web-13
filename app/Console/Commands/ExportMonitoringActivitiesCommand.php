<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\MonitoringActivity;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class ExportMonitoringActivitiesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'monitoring:export-activities
                            {--ids=* : Activity IDs to export}
                            {--relations=basic : Include relations (basic|with_relations|full)}
                            {--email= : Email address to send the export to}
                            {--filename= : Custom filename for the export}
                            {--temp-file= : Path to temporary file containing export parameters}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Export monitoring activities to JSON file and send via email';

    /**
     * Chunk size for processing
     */
    const CHUNK_SIZE = 500;

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // Check if using temp file (for large exports from Nova)
        $tempFile = $this->option('temp-file');

        if ($tempFile && file_exists($tempFile)) {
            // Load from temp file
            $data = json_decode(file_get_contents($tempFile), true);
            @unlink($tempFile); // Clean up temp file

            if (!$data) {
                $this->error('Failed to parse temp file: ' . $tempFile);
                return 1;
            }

            $activityIds = $data['activity_ids'];
            $includeRelations = $data['include_relations'] ?? 'basic';
            $userEmail = $data['user_email'] ?? null;
            $filename = $data['filename'] ?? 'monitoring_activities_export_' . now()->format('Y-m-d_His') . '.json';
        } else {
            // Use command line arguments
            $activityIds = $this->option('ids');
            $includeRelations = $this->option('relations') ?? 'basic';
            $userEmail = $this->option('email');
            $filename = $this->option('filename') ?? 'monitoring_activities_export_' . now()->format('Y-m-d_His') . '.json';
        }

        if (empty($activityIds)) {
            $this->error('No activity IDs provided');
            return 1;
        }

        $totalRecords = count($activityIds);
        $this->info("Starting export of {$totalRecords} monitoring activities...");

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

            $this->info("Export completed successfully: {$filename}");

            // Send email if provided
            if ($userEmail) {
                $this->sendEmail($userEmail, $filename, $publicPath, $totalRecords, $includeRelations);
                $this->info("Email sent to: {$userEmail}");
            }

            return 0;

        } catch (\Exception $e) {
            $this->error('Export failed: ' . $e->getMessage());
            $this->error($e->getTraceAsString());

            // Send failure email if email provided
            if ($userEmail) {
                $this->sendFailureEmail($userEmail, $filename, $e->getMessage(), $totalRecords);
            }

            return 1;
        }
    }

    /**
     * Write JSON file with chunked processing
     *
     * @param string $filePath
     * @param array $activityIds
     * @param string $includeRelations
     * @param int $totalRecords
     * @return void
     */
    protected function writeJsonFile(string $filePath, array $activityIds, string $includeRelations, int $totalRecords)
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

            // Process activities in chunks
            $processedCount = 0;
            $chunks = array_chunk($activityIds, self::CHUNK_SIZE);
            $bar = $this->output->createProgressBar(count($chunks));

            foreach ($chunks as $chunkIds) {
                // Use raw queries to avoid transaction issues
                $activities = DB::table('monitoring_activities')
                    ->whereIn('id', $chunkIds)
                    ->get();

                // Fetch relations separately if needed
                $usersData = [];
                $agribusinessesData = [];

                if ($includeRelations !== 'basic' && $activities->isNotEmpty()) {
                    $userIds = $activities->pluck('user_id')->filter()->unique()->toArray();
                    $agribusinessIds = $activities->pluck('agribusiness_id')->filter()->unique()->toArray();

                    if (!empty($userIds)) {
                        $usersData = DB::table('users')
                            ->whereIn('id', $userIds)
                            ->select('id', 'name', 'email')
                            ->get()
                            ->keyBy('id')
                            ->toArray();
                    }

                    if (!empty($agribusinessIds)) {
                        $agribusinessesData = DB::table('agribusinesses')
                            ->whereIn('id', $agribusinessIds)
                            ->select('id', 'name', 'reference')
                            ->get()
                            ->keyBy('id')
                            ->toArray();
                    }
                }

                foreach ($activities as $activity) {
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

                    // Add relations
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
                    }

                    $jsonLine = json_encode($data, JSON_UNESCAPED_UNICODE);

                    $processedCount++;
                    if ($processedCount < $totalRecords) {
                        $jsonLine .= ',';
                    }

                    fwrite($fileHandle, "    " . $jsonLine . "\n");
                }

                unset($activities, $usersData, $agribusinessesData);
                $bar->advance();
            }

            $bar->finish();
            $this->newLine();

            // Write JSON footer
            fwrite($fileHandle, "  ]\n");
            fwrite($fileHandle, "}\n");

        } finally {
            fclose($fileHandle);
        }
    }

    /**
     * Send success email with download link
     *
     * @param string $email
     * @param string $filename
     * @param string $filePath
     * @param int $totalRecords
     * @param string $exportType
     * @return void
     */
    protected function sendEmail(string $email, string $filename, string $filePath, int $totalRecords, string $exportType)
    {
        $downloadUrl = url("exports/{$filename}");

        Mail::send('emails.export-complete', [
            'filename' => $filename,
            'downloadUrl' => $downloadUrl,
            'totalRecords' => $totalRecords,
            'exportType' => $exportType,
        ], function ($message) use ($email, $filename, $filePath) {
            $message->to($email)
                    ->subject('Monitoring Activities Export Complete')
                    ->attach($filePath, [
                        'as' => $filename,
                        'mime' => 'application/json',
                    ]);
        });
    }

    /**
     * Send failure email
     *
     * @param string $email
     * @param string $filename
     * @param string $errorMessage
     * @param int $totalRecords
     * @return void
     */
    protected function sendFailureEmail(string $email, string $filename, string $errorMessage, int $totalRecords)
    {
        Mail::send('emails.export-failed', [
            'filename' => $filename,
            'errorMessage' => $errorMessage,
            'totalRecords' => $totalRecords,
        ], function ($message) use ($email) {
            $message->to($email)
                    ->subject('Monitoring Activities Export Failed');
        });
    }
}
