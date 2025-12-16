<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;
use App\Models\Delegation;
use App\Models\FarmerSyncJob;
use App\Jobs\ProcessFarmerSync;
use Log;
class SyncFarmersDB extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmers:sync {file? : The CSV file path to sync} {--chunk-size=1000 : Number of rows to process per chunk} {--sync-job-id= : The sync job ID to track progress}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync farmers from CSV file to database with chunked processing support';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $filePath = $this->argument('file') ?: storage_path('farmers_sync_oct_1.csv');
        $chunkSize = (int) $this->option('chunk-size');
        $syncJobId = $this->option('sync-job-id');

        if (!file_exists($filePath)) {
            $this->error('File not found: ' . $filePath);
            return 1;
        }

        $file = fopen($filePath, 'r');
        if ($file === false) {
            $this->error('Unable to open file.');
            return 1;
        }

        // Get the header row
        $header = fgetcsv($file, 1000, ';');
        if ($header === false) {
            $this->error('Unable to read header row.');
            fclose($file);
            return 1;
        }

        // Count the total number of rows
        $totalRows = 0;
        while (fgetcsv($file, 1000, ';') !== false) {
            $totalRows++;
        }
        fclose($file);

        $this->info("Total rows to process: {$totalRows}");
        $this->info("Chunk size: {$chunkSize}");

        // Create or update sync job record
        if ($syncJobId) {
            $syncJob = FarmerSyncJob::find($syncJobId);
            if (!$syncJob) {
                $this->error("Sync job {$syncJobId} not found");
                return 1;
            }
        } else {
            $syncJob = FarmerSyncJob::create([
                'file_path' => $filePath,
                'total_rows' => $totalRows,
                'processed_rows' => 0,
                'failed_rows' => 0,
                'status' => 'processing',
                'started_at' => now(),
            ]);
            $this->info("Created sync job with ID: {$syncJob->id}");
        }

        // Dispatch jobs in chunks
        $chunks = ceil($totalRows / $chunkSize);
        $this->info("Dispatching {$chunks} jobs to queue...");

        for ($i = 0; $i < $chunks; $i++) {
            $offset = $i * $chunkSize;
            $limit = min($chunkSize, $totalRows - $offset);

            ProcessFarmerSync::dispatch($filePath, $offset, $limit, $syncJob->id)
                ->onQueue('farmer-sync');

            $this->info("Dispatched chunk " . ($i + 1) . " of {$chunks} (offset: {$offset}, limit: {$limit})");
        }

        $this->info("\nAll jobs dispatched successfully.");
        $this->info("Monitor progress at: /api/farmer-sync/status/{$syncJob->id}");
        $this->info("Run 'php artisan horizon' to process the queue.");

        return 0;
    }
}
