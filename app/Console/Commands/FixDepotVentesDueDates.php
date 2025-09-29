<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Depotvente;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FixDepotVentesDueDates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'depotventes:fix-due-dates 
                            {--dry-run : Run the command in dry-run mode to see what would be updated}
                            {--chunk=100 : Number of records to process at a time}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fix depot_ventes where due_date is less than purchase date by setting due_date to one month after purchase date';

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
        $dryRun = $this->option('dry-run');
        $chunkSize = (int) $this->option('chunk');
        
        $this->info('Starting to fix depot_ventes due dates...');
        
        if ($dryRun) {
            $this->warn('Running in DRY-RUN mode - no changes will be saved');
        }
        
        $totalCount = 0;
        $updatedCount = 0;
        $errorCount = 0;
        
        // Process in chunks to avoid memory issues
        Depotvente::with(['purchase'])
            ->chunkById($chunkSize, function ($depotventes) use ($dryRun, &$totalCount, &$updatedCount, &$errorCount) {
                foreach ($depotventes as $depotvente) {
                    $totalCount++;
                    
                    try {
                        // Check if purchase exists
                        if (!$depotvente->purchase) {
                            $this->error("Depot vente ID {$depotvente->id} has no associated purchase - skipping");
                            $errorCount++;
                            continue;
                        }
                        
                        $purchaseDate = Carbon::parse($depotvente->purchase->created_at);
                        $currentDueDate = $depotvente->due_date ? Carbon::parse($depotvente->due_date) : null;
                        
                        // Check if due date is less than purchase date or if due date is null
                        if (!$currentDueDate || $currentDueDate->lt($purchaseDate)) {
                            $newDueDate = $purchaseDate->copy()->addMonth();
                            
                            $this->line(sprintf(
                                "Depot vente ID: %d | Purchase date: %s | Current due date: %s | New due date: %s",
                                $depotvente->id,
                                $purchaseDate->format('Y-m-d'),
                                $currentDueDate ? $currentDueDate->format('Y-m-d') : 'NULL',
                                $newDueDate->format('Y-m-d')
                            ));
                            
                            if (!$dryRun) {
                                $depotvente->update([
                                    'due_date' => $newDueDate->format('Y-m-d')
                                ]);
                            }
                            
                            $updatedCount++;
                        }
                    } catch (\Exception $e) {
                        $this->error("Error processing depot vente ID {$depotvente->id}: " . $e->getMessage());
                        $errorCount++;
                    }
                }
                
                // Show progress
                $this->info("Processed {$totalCount} records so far...");
            });
        
        // Show summary
        $this->newLine();
        $this->info('=== SUMMARY ===');
        $this->info("Total records processed: {$totalCount}");
        $this->info("Records that needed update: {$updatedCount}");
        $this->info("Records with errors: {$errorCount}");
        $this->info("Records that were already correct: " . ($totalCount - $updatedCount - $errorCount));
        
        if ($dryRun) {
            $this->newLine();
            $this->warn('This was a DRY-RUN - no changes were saved to the database');
            $this->warn('Run the command without --dry-run to apply the changes');
        } else {
            $this->success('Due dates have been successfully updated!');
        }
        
        return 0;
    }
}