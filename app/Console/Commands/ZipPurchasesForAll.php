<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use App\Models\Agribusiness;
use App\Models\Purchase;
use Carbon\Carbon;

class ZipPurchasesForAll extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:purchasesAll
                            {--recent-only : Only process cooperatives with recent transactions}
                            {--days=1 : Number of days to look back for recent transactions (default: 1)}
                            {--minutes= : Number of minutes to look back (overrides --days, ideal for scheduled runs)}
                            {--incremental : Use incremental mode - append to existing files instead of full rewrite}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Zip purchase items of all cooperatives (supports incremental updates for scheduled runs)';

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
        $recentOnly = $this->option('recent-only');
        $minutes = $this->option('minutes');
        $days = (int) $this->option('days');
        $incremental = $this->option('incremental');

        // Minutes takes precedence over days
        if ($minutes) {
            $timeWindow = (int) $minutes;
            $unit = 'minutes';
            $this->info("Starting to process cooperatives with transactions in the last {$timeWindow} minutes...");
            if ($incremental) {
                $this->info("Mode: Incremental (append to existing files)");
            }
            return $this->processRecentCooperatives($timeWindow, $unit, $incremental);
        } elseif ($recentOnly) {
            $this->info("Starting to process cooperatives with transactions in the last {$days} days...");
            if ($incremental) {
                $this->info("Mode: Incremental (append to existing files)");
            }
            return $this->processRecentCooperatives($days, 'days', $incremental);
        } else {
            $this->info("Starting to process all cooperatives...");
            return $this->processAllCooperatives();
        }
    }

    /**
     * Process all cooperatives
     *
     * @return int
     */
    private function processAllCooperatives()
    {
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

    /**
     * Process only cooperatives with recent transactions
     *
     * @param int $timeWindow Number of time units to look back
     * @param string $unit Time unit ('days' or 'minutes')
     * @param bool $incremental Whether to use incremental mode
     * @return int
     */
    private function processRecentCooperatives($timeWindow, $unit = 'days', $incremental = false)
    {
        $processedCount = 0;
        $errorCount = 0;
        $skippedCount = 0;

        try {
            // Calculate the date to look back from
            $sinceDate = $unit === 'minutes'
                ? Carbon::now()->subMinutes($timeWindow)
                : Carbon::now()->subDays($timeWindow);

            $this->info("Looking for cooperatives with purchases since: {$sinceDate->format('Y-m-d H:i:s')}");

            $queryStartTime = microtime(true);

            // Get agribusiness IDs with recent purchases using optimized SQL Server query
            // Uses raw SQL to avoid parameter binding issues and optimize for SQL Server
            // This query is highly optimized for SQL Server with proper indexing
            $agribusinessIdsWithRecentPurchases = \DB::select("
                SELECT DISTINCT u.agribusiness_id
                FROM purchases p WITH (NOLOCK)
                INNER JOIN users u WITH (NOLOCK) ON p.user_id = u.id
                WHERE p.created_at >= ?
                  AND u.type = 'delegue'
                  AND u.agribusiness_id IS NOT NULL
            ", [$sinceDate]);

            // Extract IDs from result objects
            $agribusinessIdsWithRecentPurchases = array_map(
                fn($row) => $row->agribusiness_id,
                $agribusinessIdsWithRecentPurchases
            );

            $queryTime = microtime(true) - $queryStartTime;
            $this->info("Query completed in " . number_format($queryTime, 3) . "s");

            if (empty($agribusinessIdsWithRecentPurchases)) {
                $this->warn("No cooperatives found with recent transactions in the last {$timeWindow} {$unit}.");
                return 0;
            }

            $totalWithRecent = count($agribusinessIdsWithRecentPurchases);
            $this->info("Found {$totalWithRecent} cooperative(s) with recent transactions.\n");

            // Get total count of all agribusinesses for comparison
            $totalAgribusinesses = Agribusiness::count();

            // Process cooperatives in chunks to avoid SQL Server 2100 parameter limit
            // Using 500 as chunk size (well below 2100 limit) for safe querying
            // Then process them in smaller batches of 10 for memory efficiency
            $sqlServerSafeChunks = array_chunk($agribusinessIdsWithRecentPurchases, 500);

            foreach ($sqlServerSafeChunks as $sqlChunk) {
                // Fetch agribusinesses from database in SQL-safe chunks
                $agribusinessesInChunk = Agribusiness::whereIn('id', $sqlChunk)->get();

                // Process them in smaller batches for memory efficiency
                foreach ($agribusinessesInChunk->chunk(10) as $agribusinessBatch) {
                    foreach ($agribusinessBatch as $agribusiness) {
                        try {
                            $this->info("Processing cooperative: {$agribusiness->name} ({$agribusiness->reference})");

                            $commandOptions = ['--coop' => $agribusiness->reference];

                            // Add incremental mode if enabled
                            if ($incremental) {
                                $commandOptions['--incremental'] = true;
                                $commandOptions['--since'] = $sinceDate->format('Y-m-d H:i:s');
                            }

                            Artisan::call('zip:items', $commandOptions);

                            $processedCount++;
                            $this->info("✓ Completed: {$agribusiness->name}");
                        } catch (\Exception $e) {
                            $errorCount++;
                            $this->error("✗ Failed: {$agribusiness->name} - {$e->getMessage()}");
                        }
                    }
                }
            }

            $skippedCount = $totalAgribusinesses - $processedCount - $errorCount;

            $this->info("\n" . str_repeat('=', 50));
            $this->info("Summary:");
            $this->info("- Mode: " . ($incremental ? "Incremental (append)" : "Full rewrite"));
            $this->info("- Time window: Last {$timeWindow} {$unit}");
            $this->info("- Total cooperatives: {$totalAgribusinesses}");
            $this->info("- Processed (with recent transactions): {$processedCount}");
            $this->info("- Skipped (no recent transactions): {$skippedCount}");
            if ($errorCount > 0) {
                $this->warn("- Failed: {$errorCount}");
            }
            $this->info("- Performance gain: " . number_format(($skippedCount / $totalAgribusinesses) * 100, 1) . "% reduction");
            $this->info(str_repeat('=', 50));

            return 0;
        } catch (\Exception $e) {
            $this->error("Critical error: {$e->getMessage()}");
            return 1;
        }
    }
}
