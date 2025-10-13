<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use App\Models\MonitoringActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdatePurchaseUserFromMonitoring extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:update-user-from-monitoring {user_id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update purchase user_id based on monitoring activity user_id for a specific user';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $oldUserId = $this->argument('user_id');

        $this->info("Looking for purchases by user: {$oldUserId}");

        // Find all purchases by this user
        $purchases = Purchase::where('user_id', $oldUserId)->get();

        if ($purchases->isEmpty()) {
            $this->warn("No purchases found for user: {$oldUserId}");
            return 0;
        }

        $this->info("Found {$purchases->count()} purchases");

        $updatedCount = 0;
        $skippedCount = 0;
        $errorCount = 0;
        $userNotFoundCount = 0;

        $progressBar = $this->output->createProgressBar($purchases->count());
        $progressBar->start();

        foreach ($purchases as $purchase) {
            try {
                // Find monitoring activity for this purchase using reference_synchro
                if (!$purchase->reference_synchro) {
                    $this->newLine();
                    $this->warn("No reference_synchro for purchase: {$purchase->id}");
                    $skippedCount++;
                    $progressBar->advance();
                    continue;
                }

                // Search for monitoring activity that contains this purchase's reference_synchro
                $monitoringActivity = MonitoringActivity::where('activity_type', 'GENERIC_API_REQUEST')
                    ->whereNotNull('activity_input')
                    ->whereRaw("JSON_VALUE(activity_input, '$.parameters.id') = ?", [$purchase->reference_synchro])
                    ->first();

                if (!$monitoringActivity) {
                    $this->newLine();
                    $this->warn("No monitoring activity found for purchase: {$purchase->id} (ref: {$purchase->reference_synchro})");
                    $skippedCount++;
                    $progressBar->advance();
                    continue;
                }

                // Parse activity_input to get user_id
                $activityInput = $monitoringActivity->activity_input;

                if (is_string($activityInput)) {
                    $activityInput = json_decode($activityInput, true);
                }

                // Get user_id from parameters.user_id in activity_input
                $newUserId = $activityInput['parameters']['user_id'] ?? null;

                if (!$newUserId) {
                    $this->newLine();
                    $this->warn("No user_id found in monitoring activity for purchase: {$purchase->id}");
                    $skippedCount++;
                    $progressBar->advance();
                    continue;
                }

                // Verify that the new user exists in the database
                $userExists = User::where('id', $newUserId)->exists();

                if (!$userExists) {
                    $this->newLine();
                    $this->error("User not found in database: {$newUserId} for purchase: {$purchase->id}");
                    $userNotFoundCount++;
                    $progressBar->advance();
                    continue;
                }

                // Update purchase user_id
                $purchase->user_id = $newUserId;
                $purchase->save();

                $this->newLine();
                $this->info("✓ Updated purchase {$purchase->id}: {$oldUserId} → {$newUserId}");
                $updatedCount++;

            } catch (\Exception $e) {
                $this->newLine();
                $this->error("✗ Error updating purchase {$purchase->id}: {$e->getMessage()}");
                $errorCount++;
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        // Summary
        $this->newLine();
        $this->info("=== Summary ===");
        $this->info("Total purchases: {$purchases->count()}");
        $this->info("Updated: {$updatedCount}");
        $this->warn("Skipped (no monitoring activity): {$skippedCount}");

        if ($userNotFoundCount > 0) {
            $this->error("User not found in database: {$userNotFoundCount}");
        }

        if ($errorCount > 0) {
            $this->error("Errors: {$errorCount}");
        }

        return 0;
    }
}
