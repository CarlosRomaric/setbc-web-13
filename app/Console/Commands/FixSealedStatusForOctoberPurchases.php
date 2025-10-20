<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PurchaseItem;
use App\Models\Sealed;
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

        // Use a more efficient query with JOIN instead of whereIn
        // This avoids loading all data into memory and performance issues with large whereIn
        $query = DB::table('sealeds')
            ->join('purchase_items', 'sealeds.code', '=', 'purchase_items.code')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->where('purchases.created_at', '>=', '2025-10-01 00:00:00')
            ->where('sealeds.statut', 'NO USED')
            ->whereNotNull('sealeds.code')
            ->select('sealeds.id', 'sealeds.code', 'sealeds.statut')
            ->distinct();

        $totalCount = $query->count();

        $this->info("Found {$totalCount} sealeds with status 'NO USED' linked to purchases since October 1, 2025");

        if ($totalCount === 0) {
            $this->info('No sealeds to update. Exiting.');
            return 0;
        }

        // Display sample of what will be updated
        $sample = $query->limit(10)->get();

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

        $this->info('Update code is currently commented out. Only displaying information.');

        // // Confirm before proceeding
        // if (!$this->confirm("Do you want to update {$totalCount} sealed statuses from 'NO USED' to 'USED'?")) {
        //     $this->info('Operation cancelled.');
        //     return 0;
        // }

        // // Perform the update using a single UPDATE with JOIN to avoid SQL Server's 2100 parameter limit
        // $this->info('Starting update process...');
        //
        // try {
        //     // Use UPDATE with JOIN - no parameter binding, works with unlimited records
        //     $updated = DB::update("
        //         UPDATE sealeds
        //         SET sealeds.statut = 'USED',
        //             sealeds.updated_at = GETDATE()
        //         FROM sealeds
        //         INNER JOIN purchase_items ON sealeds.code = purchase_items.code
        //         INNER JOIN purchases ON purchase_items.purchase_id = purchases.id
        //         WHERE purchases.created_at >= '2025-10-01 00:00:00'
        //         AND sealeds.statut = 'NO USED'
        //         AND sealeds.code IS NOT NULL
        //     ");
        //
        //     $this->newLine();
        //     $this->info("Update complete!");
        //     $this->info("Successfully updated: {$updated} sealeds");
        //
        // } catch (\Exception $e) {
        //     $this->error("Failed to update sealeds: " . $e->getMessage());
        //     return 1;
        // }

        return 0;
    }
}
