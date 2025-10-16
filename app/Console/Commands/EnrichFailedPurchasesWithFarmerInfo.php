<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EnrichFailedPurchasesWithFarmerInfo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:enrich-farmer-info {--file=failed_purchases_all_coop.json}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Add farmer information to failed purchases JSON by looking up farmer data';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $filename = $this->option('file');
        $filePath = storage_path($filename);

        if (!file_exists($filePath)) {
            $this->error("File {$filename} not found at {$filePath}");
            return 1;
        }

        $this->info("Loading failed purchases from {$filePath}...");

        $jsonContent = file_get_contents($filePath);
        $failedPurchases = json_decode($jsonContent, true);

        if (!is_array($failedPurchases)) {
            $this->error("Invalid JSON format in {$filename}");
            return 1;
        }

        $this->info("Processing " . count($failedPurchases) . " failed purchases...");

        $enrichedCount = 0;
        $notFoundCount = 0;

        foreach ($failedPurchases as $index => &$failedPurchase) {
            $farmerId = $failedPurchase['farmer_id'] ?? null;

            if (!$farmerId) {
                $this->warn("Activity {$failedPurchase['activity_id']}: No farmer_id found");
                continue;
            }

            $this->info("Processing farmer_id: {$farmerId}");

            // First, try to find farmer in farmers table by identifier
            $farmer = DB::connection('sqlsrv')
                ->table('farmers')
                ->where('identifier', $farmerId)
                ->first();

            if ($farmer) {
                $failedPurchase['farmer_info'] = [
                    'source' => 'farmers_table',
                    'identifier' => $farmer->identifier,
                    'lastname' => $farmer->lastname ?? null,
                    'firstname' => $farmer->firstname ?? null,
                    'birthday' => $farmer->birthday ?? null,
                    'birth_place' => $farmer->birth_place ?? null,
                    'phone' => $farmer->phone ?? null,
                    'other_phone' => $farmer->other_phone ?? null,
                    'residence' => $farmer->residence ?? null,
                    'numPieceIdentite' => $farmer->numPieceIdentite ?? null,
                ];

                $enrichedCount++;
                $this->line("✓ Found in farmers table: {$farmerId}");
            } else {
                // Not found in farmers table, search in monitoring activities
                $this->info("Not found in farmers table, searching in monitoring activities...");

                $farmerActivity = DB::connection('sqlsrv')
                    ->table('monitoring_activities')
                    ->whereNotNull('activity_input')
                    ->where('activity_input', 'LIKE', '%api/v1/farmers-synchronisation%')
                    ->where('activity_input', 'LIKE', "%{$farmerId}%")
                    ->orderBy('created_at', 'desc')
                    ->first();

                if ($farmerActivity) {
                    $activityInput = json_decode($farmerActivity->activity_input ?? '{}', true);
                    $farmers = $activityInput['parameters']['farmers'] ?? [];

                    // Find the specific farmer in the farmers array
                    $farmerData = null;
                    foreach ($farmers as $f) {
                        if (isset($f['identifier']) && $f['identifier'] === $farmerId) {
                            $farmerData = $f;
                            break;
                        }
                    }

                    if ($farmerData) {
                        $failedPurchase['farmer_info'] = [
                            'source' => 'monitoring_activity',
                            'monitoring_activity_id' => $farmerActivity->id,
                            'identifier' => $farmerData['identifier'] ?? null,
                            'lastname' => $farmerData['lastname'] ?? null,
                            'firstname' => $farmerData['firstname'] ?? null,
                            'birthday' => $farmerData['birthday'] ?? null,
                            'birth_place' => $farmerData['birth_place'] ?? null,
                            'phone' => $farmerData['phone'] ?? null,
                            'other_phone' => $farmerData['other_phone'] ?? null,
                            'residence' => $farmerData['residence'] ?? null,
                            'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
                        ];

                        $enrichedCount++;
                        $this->line("✓ Found in monitoring activity: {$farmerId}");
                    } else {
                        $notFoundCount++;
                        $failedPurchase['farmer_info'] = [
                            'source' => 'not_found',
                            'searched_identifier' => $farmerId,
                        ];
                        $this->warn("✗ Farmer {$farmerId} not found anywhere");
                    }
                } else {
                    $notFoundCount++;
                    $failedPurchase['farmer_info'] = [
                        'source' => 'not_found',
                        'searched_identifier' => $farmerId,
                    ];
                    $this->warn("✗ Farmer {$farmerId} not found anywhere");
                }
            }

            if (($index + 1) % 10 === 0) {
                $this->info("Processed " . ($index + 1) . " / " . count($failedPurchases) . " purchases...");
            }
        }

        // Save enriched data
        $enrichedJsonContent = json_encode($failedPurchases, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        file_put_contents($filePath, $enrichedJsonContent);

        $this->newLine();
        $this->info('Enrichment complete!');
        $this->info("Total purchases processed: " . count($failedPurchases));
        $this->info("Farmer info found: {$enrichedCount}");
        $this->info("Farmer info not found: {$notFoundCount}");
        $this->info("Updated file: {$filePath}");

        return 0;
    }
}
