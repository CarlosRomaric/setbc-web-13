<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AnalyzeFailedPurchases extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analyze:failed-purchases';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Analyze monitoring activities for failed purchases and check if purchase item codes exist';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Starting analysis of failed purchases...');

        // Query monitoring activities with the specific error message
        // Using LIKE for SQL Server compatibility instead of JSON functions
        $activities = DB::connection('sqlsrv')
            ->table('monitoring_activities')
            ->where('activity_output', 'LIKE', '%"success": false%')
            ->where('activity_output', 'LIKE', '%Ce producteur n\'existe pas%')
            ->get();

        $this->info("Found {$activities->count()} activities with 'Ce producteur n'existe pas' error");

        $failedPurchases = [];
        $processedCount = 0;
        $collectedCount = 0;

        foreach ($activities as $activity) {
            $processedCount++;

            $activityInput = json_decode($activity->activity_input ?? '{}', true);
            $activityOutput = json_decode($activity->activity_output ?? '{}', true);

            // Check if this is the purchase/sms/store endpoint
            if (isset($activityInput['path']) && $activityInput['path'] === 'api/v1/purchase/sms/store') {
                $parameters = $activityInput['parameters'] ?? [];
                $weights = $parameters['weights'] ?? [];

                if (!empty($weights) && isset($weights[0]['code'])) {
                    $code = $weights[0]['code'];

                    // Check if the code exists in purchase_items table
                    $purchaseItemExists = DB::connection('sqlsrv')
                        ->table('purchase_items')
                        ->where('code', $code)
                        ->exists();

                    if (!$purchaseItemExists) {
                        $collectedCount++;

                        $failedPurchases[] = [
                            'activity_id' => $activity->id,
                            'created_at' => $activity->created_at,
                            'code' => $code,
                            'farmer_id' => $parameters['farmer_id'] ?? null,
                            'user_id' => $parameters['user_id'] ?? null,
                            'purchase_id' => $parameters['id'] ?? null,
                            'weights' => $weights,
                            'activity_input' => $activityInput,
                            'activity_output' => $activityOutput,
                        ];

                        $this->line("✗ Activity ID {$activity->id}: Code {$code} does NOT exist in purchase_items");
                    } else {
                        $this->line("✓ Activity ID {$activity->id}: Code {$code} exists in purchase_items");
                    }
                }
            }

            if ($processedCount % 100 === 0) {
                $this->info("Processed {$processedCount} activities...");
            }
        }

        // Save results to storage
        $jsonContent = json_encode($failedPurchases, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        Storage::put('failed_purchases_all_coop.json', $jsonContent);

        $this->newLine();
        $this->info('Analysis complete!');
        $this->info("Total activities processed: {$processedCount}");
        $this->info("Failed purchases collected (code not found): {$collectedCount}");
        $this->info("Results saved to: storage/app/failed_purchases_all_coop.json");

        return 0;
    }
}
