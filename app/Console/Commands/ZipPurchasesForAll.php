<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use App\Models\Agribusiness;

class ZipPurchasesForAll extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:purchasesAll';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'zip purchase items of all cooperatives';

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
        $this->info("Starting to process all cooperatives...");

        $processedCount = 0;
        $errorCount = 0;

        try {
            // Process agribusinesses in chunks of 10 to avoid memory issues
            Agribusiness::chunk(10, function ($agribusinesses) use (&$processedCount, &$errorCount) {
                foreach ($agribusinesses as $agribusiness) {
                    try {
                        $this->info("Processing cooperative: {$agribusiness->name} ({$agribusiness->reference})");

                        Artisan::call('zip:items', [
                            '--coop' => $agribusiness->reference
                        ]);

                        $processedCount++;
                        $this->info("✓ Completed: {$agribusiness->name}");
                    } catch (\Exception $e) {
                        $errorCount++;
                        $this->error("✗ Failed: {$agribusiness->name} - {$e->getMessage()}");
                    }
                }
            });

            $this->info("\n" . str_repeat('=', 50));
            $this->info("Summary:");
            $this->info("- Processed: {$processedCount} cooperatives");
            if ($errorCount > 0) {
                $this->warn("- Failed: {$errorCount} cooperatives");
            }
            $this->info(str_repeat('=', 50));

            return 0;
        } catch (\Exception $e) {
            $this->error("Critical error: {$e->getMessage()}");
            return 1;
        }
    }
}
