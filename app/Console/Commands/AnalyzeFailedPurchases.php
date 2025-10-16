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

        // First, let's check the total count and sample a few records
        $totalActivities = DB::connection('sqlsrv')
            ->table('monitoring_activities')
            ->count();

        $this->info("Total monitoring activities: {$totalActivities}");

        // Try different search patterns
        $this->info("Searching for activities with error message...");

        // Get all activities and filter in PHP since SQL Server JSON handling might be tricky
        $activities = DB::connection('sqlsrv')
            ->table('monitoring_activities')
            ->whereNotNull('activity_output')
            ->where('activity_output', 'LIKE', '%producteur%')
            ->get();

        $this->info("Found {$activities->count()} activities containing 'producteur'");

        // Filter more specifically in PHP
        $filteredActivities = $activities->filter(function($activity) {
            $output = json_decode($activity->activity_output ?? '{}', true);

            if (isset($output['response_data'])) {
                $responseData = $output['response_data'];
                return isset($responseData['success']) &&
                       $responseData['success'] === false &&
                       isset($responseData['message']) &&
                       strpos($responseData['message'], "Ce producteur n'existe pas") !== false;
            }

            return false;
        });

        $this->info("Found {$filteredActivities->count()} activities with 'Ce producteur n'existe pas' error");

        $failedPurchases = [];
        $processedCount = 0;
        $collectedCount = 0;

        foreach ($filteredActivities as $activity) {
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
