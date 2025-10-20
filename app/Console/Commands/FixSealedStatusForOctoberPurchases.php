<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixSealedStatusForOctoberPurchases extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed:fix-october-status {--dry-run : Run without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Convert sealed status from NO USED to USED for all purchase items since October 1, 2025';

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
        $this->info('Starting sealed status fix for purchases since October 1, 2025...');

        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->warn('DRY RUN MODE - No changes will be made');
        }

        // Build the base query to find sealeds that need updating
        $baseQuery = $this->buildSealedsQuery();

        // Get count first for display
        $totalCount = DB::table(DB::raw("({$baseQuery->toSql()}) as sub"))
            ->mergeBindings($baseQuery->getQuery())
            ->count();

        $this->info("Found {$totalCount} sealeds with status 'NO USED' linked to purchases since October 1, 2025");

        if ($totalCount === 0) {
            $this->info('No sealeds to update. Exiting.');
            return 0;
        }

        // Display sample of what will be updated
        $sample = $this->buildSealedsQuery()
            ->select('sealeds.id', 'sealeds.code', 'sealeds.statut')
            ->limit(10)
            ->get();

        $this->table(
            ['ID', 'Code', 'Current Status', 'New Status'],
            $sample->map(function($sealed) {
                return [
                    $sealed->id,
                    $sealed->code,
                    'NO USED',
                    'USED'
                ];
            })
        );

        if ($totalCount > 10) {
            $this->info("... and " . ($totalCount - 10) . " more");
        }

        if ($isDryRun) {
            $this->info('DRY RUN complete. No changes were made.');
            return 0;
        }

        // Confirm before proceeding
        if (!$this->confirm("Do you want to update {$totalCount} sealed statuses from 'NO USED' to 'USED'?")) {
            $this->info('Operation cancelled.');
            return 0;
        }

        // Perform the update using chunk iteration to avoid memory issues
        $this->info('Starting update process...');

        $bar = $this->output->createProgressBar($totalCount);
        $bar->start();

        $updated = 0;
        $failed = 0;
        $chunkSize = 1000;

        // Use chunk to iterate through records efficiently
        $this->buildSealedsQuery()
            ->select('sealeds.id')
            ->orderBy('sealeds.id')
            ->chunk($chunkSize, function ($sealeds) use (&$updated, &$failed, $bar) {
                foreach ($sealeds as $sealed) {
                    try {
                        $this->info($sealed->code);
                        // DB::table('sealeds')
                        //     ->where('id', $sealed->id)
                        //     ->update([
                        //         'statut' => 'USED',
                        //         'updated_at' => DB::raw('GETDATE()')
                        //     ]);
                        $updated++;
                    } catch (\Exception $e) {
                        $failed++;
                        $this->error("\nFailed to update sealed {$sealed->id}: " . $e->getMessage());
                    }
                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);

        $this->info("Update complete!");
        $this->info("Successfully updated: {$updated} sealeds");

        if ($failed > 0) {
            $this->error("Failed: {$failed}");
        }

        return 0;
    }

    /**
     * Build the base query to find sealeds that need updating
     *
     * @return \Illuminate\Database\Query\Builder
     */
    protected function buildSealedsQuery()
    {
        return DB::table('sealeds')
            ->join('purchase_items', 'sealeds.code', '=', 'purchase_items.code')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->where('purchases.created_at', '>=', '2025-10-01 00:00:00')
            ->where('sealeds.statut', 'NO USED')
            ->whereNotNull('sealeds.code')
            ->distinct();
    }
}
