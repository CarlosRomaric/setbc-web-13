<?php

namespace App\Console\Commands;

use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProcessFailedActivities extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'activities:process-failed {--file=failed_activities.json : The JSON file name in storage folder}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process failed SMS purchase activities from JSON file and recreate purchases';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $fileName = $this->option('file');
        $filePath = storage_path($fileName);

        if (!file_exists($filePath)) {
            $this->error("File not found: {$filePath}");
            return 1;
        }

        $this->info("Reading file: {$filePath}");
        $jsonContent = file_get_contents($filePath);
        $activities = json_decode($jsonContent, true);

        if (!is_array($activities)) {
            $this->error("Invalid JSON format");
            return 1;
        }

        $this->info("Found " . count($activities) . " activities to process");

        $processed = 0;
        $skipped = 0;
        $errors = 0;

        $bar = $this->output->createProgressBar(count($activities));
        $bar->start();

        foreach ($activities as $activity) {
            try {
                // Check if this is a SMS purchase activity
                if (!$this->isSMSPurchaseActivity($activity)) {
                    $skipped++;
                    $bar->advance();
                    continue;
                }

                DB::beginTransaction();

                // Process the activity
                $this->processActivity($activity);

                DB::commit();
                $processed++;

            } catch (\Exception $e) {
                DB::rollBack();
                $errors++;
                $this->newLine();
                $this->error("Error processing activity: " . $e->getMessage());
                $this->error("Activity ID: " . ($activity['id'] ?? 'unknown'));
                $this->error("Stack trace: " . $e->getTraceAsString());
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Processing complete!");
        $this->info("Processed: {$processed}");
        $this->info("Skipped: {$skipped}");
        $this->info("Errors: {$errors}");

        return 0;
    }

    /**
     * Check if activity is a SMS purchase
     *
     * @param array $activity
     * @return bool
     */
    protected function isSMSPurchaseActivity(array $activity): bool
    {
        if (!isset($activity['activity_input'])) {
            return false;
        }

        $input = is_string($activity['activity_input'])
            ? json_decode($activity['activity_input'], true)
            : $activity['activity_input'];

        if (!$input || !isset($input['path'])) {
            return false;
        }

        // Check if path matches SMS purchase
        return strpos($input['path'], 'api/v1/purchase/sms/store') !== false;
    }

    /**
     * Process a single activity
     *
     * @param array $activity
     * @return void
     */
    protected function processActivity(array $activity): void
    {
        // Parse activity input
        $input = is_string($activity['activity_input'])
            ? json_decode($activity['activity_input'], true)
            : $activity['activity_input'];

        if (!$input || !isset($input['parameters'])) {
            throw new \Exception("Invalid activity input structure");
        }

        $params = $input['parameters'];

        // Debug: Show full activity structure
        $this->newLine();
        $this->line("=== Processing Activity ===");
        $this->line("Activity keys: " . implode(', ', array_keys($activity)));
        $this->line("Input keys: " . implode(', ', array_keys($input)));
        $this->line("Parameters keys: " . implode(', ', array_keys($params)));

        // Check if there's farmer_info in the activity root
        if (isset($activity['farmer_info'])) {
            $this->line(">>> FOUND farmer_info IN ACTIVITY ROOT!");
            $this->line("Farmer data: " . json_encode($activity['farmer_info']));
            $params['farmer_info'] = $activity['farmer_info'];
        }

        // Also check for 'farmer' key at different levels
        if (isset($activity['farmer'])) {
            $this->line(">>> FOUND farmer IN ACTIVITY ROOT!");
            $this->line("Farmer data: " . json_encode($activity['farmer']));
            $params['farmer_info'] = $activity['farmer'];
        }
        if (isset($input['farmer'])) {
            $this->line(">>> FOUND farmer IN INPUT!");
            $this->line("Farmer data: " . json_encode($input['farmer']));
            $params['farmer_info'] = $input['farmer'];
        }
        if (isset($params['farmer'])) {
            $this->line(">>> FOUND farmer IN PARAMS!");
            $this->line("Farmer data: " . json_encode($params['farmer']));
            $params['farmer_info'] = $params['farmer'];
        }

        $this->newLine();

        // Validate required fields
        $this->validateParameters($params);

        // Get or create farmer
        $farmer = $this->getOrCreateFarmer($params);

        // Create purchase
        $purchase = $this->createPurchase($farmer, $params);

        // Create purchase items
        $this->createPurchaseItems($purchase, $params);
    }

    /**
     * Validate required parameters
     *
     * @param array $params
     * @return void
     */
    protected function validateParameters(array $params): void
    {
        $required = ['farmer_id', 'user_id', 'weights'];

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                throw new \Exception("Missing required field: {$field}");
            }
        }

        if (!is_array($params['weights']) || empty($params['weights'])) {
            throw new \Exception("Weights array is empty or invalid");
        }
    }

    /**
     * Get existing farmer or create new one
     *
     * @param array $params
     * @return Farmer
     */
    protected function getOrCreateFarmer(array $params): Farmer
    {
        $farmerId = $params['farmer_id'];

        // Try to find existing farmer by identifier
        $farmer = Farmer::where('identifier', $farmerId)->first();

        if ($farmer) {
            $this->line("Found existing farmer: {$farmerId}");
            return $farmer;
        }

        // Create new farmer
        $this->line("Creating new farmer: {$farmerId}");

        // Check if farmer_info exists in params
        $farmerInfo = $params['farmer_info'] ?? null;

        // Debug: Show what we received
        if ($farmerInfo) {
            $this->line("  farmer_info found: " . json_encode($farmerInfo));
        } else {
            $this->line("  No farmer_info found in params. Keys available: " . implode(', ', array_keys($params)));
        }

        if ($farmerInfo && is_array($farmerInfo) && !empty($farmerInfo)) {
            // Create farmer with provided info
            $this->line("  Creating farmer with provided info");
            $farmer = Farmer::create([
                'id' => Str::uuid()->toString(),
                'identifier' => $farmerId,
                'firstname' => $farmerInfo['firstname'] ?? 'Anonymous',
                'lastname' => $farmerInfo['lastname'] ?? 'Farmer',
                'phone' => $farmerInfo['phone'] ?? $farmerId,
                'residence' => $farmerInfo['residence'] ?? '',
                'kyc' => -2,
                'agribusiness_id' => $this->getUserAgribusinessId($params['user_id']),
                'departement' => $farmerInfo['departement'] ?? '',
                'delegation' => $farmerInfo['delegation'] ?? '',
            ]);
        } else {
            // Create anonymous farmer
            $this->line("  Creating ANONYMOUS farmer (no farmer_info available)");
            $farmer = Farmer::create([
                'id' => $farmerId, // Use farmer_id as ID
                'identifier' => $farmerId,
                'firstname' => 'Anonymous',
                'lastname' => 'Farmer',
                'phone' => $farmerId,
                'residence' => '',
                'kyc' => -2,
                'agribusiness_id' => $this->getUserAgribusinessId($params['user_id']),
                'departement' => '',
                'delegation' => '',
            ]);
        }

        return $farmer;
    }

    /**
     * Get user's agribusiness ID
     *
     * @param string $userId
     * @return string|null
     */
    protected function getUserAgribusinessId(string $userId): ?string
    {
        $user = User::find($userId);
        return $user ? $user->agribusiness_id : null;
    }

    /**
     * Create purchase record
     *
     * @param Farmer $farmer
     * @param array $params
     * @return Purchase
     */
    protected function createPurchase(Farmer $farmer, array $params): Purchase
    {
        // Calculate cash amount from weights
        $cashAmount = $this->calculateCashAmount($params['weights']);

        // Generate reference if not provided
        $reference = $params['reference'] ?? $this->generatePurchaseReference();

        $purchase = Purchase::create([
            'id' => Str::uuid()->toString(),
            'reference' => $reference,
            'farmer_id' => $farmer->id,
            'user_id' => $params['user_id'],
            'amount_push' => $params['amount_push'] ?? 0,
            'cash_amount' => $cashAmount,
            'latitude' => $params['latitude'] ?? null,
            'longitude' => $params['longitude'] ?? null,
            'origin' => $params['origin'] ?? null,
            'type' => $params['type'] ?? null,
            'year_id' => $params['year_id'] ?? null,
            'status' => 'PAYE',
            'certifications' => $params['certificate'] ?? $params['certifications'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $purchase;
    }

    /**
     * Generate unique purchase reference
     *
     * @return string
     */
    protected function generatePurchaseReference(): string
    {
        // Generate reference like: PUR-20251015-XXXXX
        $date = now()->format('Ymd');
        $random = strtoupper(Str::random(5));

        $reference = "PUR-{$date}-{$random}";

        // Check if reference exists, if so, regenerate
        while (Purchase::where('reference', $reference)->exists()) {
            $random = strtoupper(Str::random(5));
            $reference = "PUR-{$date}-{$random}";
        }

        return $reference;
    }

    /**
     * Create purchase items from weights array
     *
     * @param Purchase $purchase
     * @param array $params
     * @return void
     */
    protected function createPurchaseItems(Purchase $purchase, array $params): void
    {
        $weights = $params['weights'];

        // If weights is a string, try to parse it
        if (is_string($weights)) {
            $weights = json_decode($weights, true);
            if (!$weights) {
                return;
            }
        }

        if (!is_array($weights)) {
            return;
        }

        foreach ($weights as $weightData) {
            // Extract weight value from object or use directly if numeric
            $weightValue = null;
            $code = null;

            if (is_array($weightData)) {
                // Weight is an object with 'weight' and 'code' properties
                $weightValue = $weightData['weight'] ?? null;
                $code = $weightData['code'] ?? null;
            } elseif (is_numeric($weightData)) {
                // Weight is a direct numeric value
                $weightValue = $weightData;
            } else {
                continue;
            }

            if (!is_numeric($weightValue) || $weightValue <= 0) {
                continue;
            }

            $amount = $weightValue * 2800;

            PurchaseItem::create([
                'id' => Str::uuid()->toString(),
                'purchase_id' => $purchase->id,
                'weight' => $weightValue,
                'amount' => $amount,
                'code' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Calculate total cash amount from weights
     *
     * @param array $weights
     * @return float
     */
    protected function calculateCashAmount(array $weights): float
    {
        $total = 0;

        foreach ($weights as $weightData) {
            $weightValue = null;

            if (is_array($weightData)) {
                // Weight is an object with 'weight' property
                $weightValue = $weightData['weight'] ?? null;
            } elseif (is_numeric($weightData)) {
                // Weight is a direct numeric value
                $weightValue = $weightData;
            }

            if (is_numeric($weightValue) && $weightValue > 0) {
                $total += $weightValue * 2800;
            }
        }

        return $total;
    }
}
