<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Delegation;
use Illuminate\Support\Facades\Artisan;

class ZipAllSealedsSeries extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:allSealeds';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'zip all sealeds in series';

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
        $this->info("Starting to process all delegations...");

        $processedCount = 0;
        $errorCount = 0;

        try {
            // Process delegations in chunks of 5 to avoid memory issues
            Delegation::chunk(5, function ($delegations) use (&$processedCount, &$errorCount) {
                $this->info("Processing chunk of " . $delegations->count() . " delegations: " . $delegations->pluck('delegation_name')->implode(', '));

                foreach ($delegations as $delegation) {
                    try {
                        $this->info("Processing delegation: {$delegation->delegation_name}");

                        $exitCode = Artisan::call('zip:series', [
                            '--dr' => $delegation->delegation_name
                        ]);

                        $output = Artisan::output();

                        if ($exitCode !== 0) {
                            $errorCount++;
                            $this->error("✗ Failed: {$delegation->delegation_name} - Exit code: {$exitCode}");
                            $this->error("Output: " . $output);
                        } else {
                            $processedCount++;
                            $this->info("✓ Completed: {$delegation->delegation_name}");
                        }
                    } catch (\Throwable $th) {
                        $errorCount++;
                        $this->error("✗ Failed: {$delegation->delegation_name} - {$th->getMessage()}");
                        $this->error("Trace: " . $th->getTraceAsString());
                    }
                }
            });

            $this->info("\n" . str_repeat('=', 50));
            $this->info("Summary:");
            $this->info("- Processed: {$processedCount} delegations");
            if ($errorCount > 0) {
                $this->warn("- Failed: {$errorCount} delegations");
            }
            $this->info(str_repeat('=', 50));

            return 0;
        } catch (\Exception $e) {
            $this->error("Critical error: {$e->getMessage()}");
            return 1;
        }
    }
}
