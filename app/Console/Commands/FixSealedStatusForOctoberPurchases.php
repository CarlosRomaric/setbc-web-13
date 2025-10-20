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

        // Get all purchase items since October 1, 2025
        $purchaseItems = PurchaseItem::whereHas('purchase', function($query) {
            $query->where('created_at', '>=', '2025-10-01 00:00:00');
        })
        ->whereNotNull('code')
        ->get();

        $this->info("Found {$purchaseItems->count()} purchase items since October 1, 2025");

        // Get unique sealed codes from these purchase items
        $sealedCodes = $purchaseItems->pluck('code')->unique()->filter();

        $this->info("Found {$sealedCodes->count()} unique sealed codes");

        // Find sealeds with status "NO USED"
        $sealedsToUpdate = Sealed::whereIn('code', $sealedCodes)
            ->where('statut', 'NO USED')
            ->get();

        $this->info("Found {$sealedsToUpdate->count()} sealeds with status 'NO USED' to convert to 'USED'");

        if ($sealedsToUpdate->count() === 0) {
            $this->info('No sealeds to update. Exiting.');
            return 0;
        }

        // Display sample of what will be updated
        $this->table(
            ['ID', 'Code', 'Current Status', 'New Status'],
            $sealedsToUpdate->take(10)->map(function($sealed) {
                return [
                    $sealed->id,
                    $sealed->code,
                    'NO USED',
                    'USED'
                ];
            })
        );

        if ($sealedsToUpdate->count() > 10) {
            $this->info("... and " . ($sealedsToUpdate->count() - 10) . " more");
        }

        if ($isDryRun) {
            $this->info('DRY RUN complete. No changes were made.');
            return 0;
        }

        $this->info('Update code is currently commented out. Only displaying information.');

        // // Confirm before proceeding
        // if (!$this->confirm("Do you want to update {$sealedsToUpdate->count()} sealed statuses from 'NO USED' to 'USED'?")) {
        //     $this->info('Operation cancelled.');
        //     return 0;
        // }

        // // Perform the update
        // $bar = $this->output->createProgressBar($sealedsToUpdate->count());
        // $bar->start();

        // $updated = 0;
        // $failed = 0;

        // foreach ($sealedsToUpdate as $sealed) {
        //     try {
        //         $sealed->statut = 'USED';
        //         $sealed->save();
        //         $updated++;
        //     } catch (\Exception $e) {
        //         $failed++;
        //         $this->error("\nFailed to update sealed {$sealed->id}: " . $e->getMessage());
        //     }
        //     $bar->advance();
        // }

        // $bar->finish();
        // $this->newLine(2);

        // $this->info("Update complete!");
        // $this->info("Successfully updated: {$updated}");

        // if ($failed > 0) {
        //     $this->error("Failed: {$failed}");
        // }

        return 0;
    }
}
