<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PaiementFailed;
use App\Models\PurchaseSms;
use App\Models\Farmer;
use App\Models\Year;
use App\Models\Speculation;
use App\Models\MonitoringActivity;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ReplayFailedPurchasesFromJson extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:replay-from-json
                            {--file=failed_purchases_all_coop.json : JSON file to read from}
                            {--notes= : Optional notes about why activities are being replayed}
                            {--replayed_by= : ID of user performing the replay (for audit)}
                            {--limit= : Limit number of activities to process}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Replay failed purchases from JSON file, creating anonymous farmers when needed';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $filename = $this->option('file');
        $filePath = storage_path($filename);
        $notes = $this->option('notes');
        $replayedBy = $this->option('replayed_by');
        $limit = $this->option('limit');

        if (!file_exists($filePath)) {
            $this->error("File not found: {$filePath}");
            return 1;
        }

        $this->info("Loading failed purchases from {$filePath}...");

        $jsonContent = file_get_contents($filePath);
        $failedPurchases = json_decode($jsonContent, true);

        if (!is_array($failedPurchases)) {
            $this->error("Invalid JSON format in {$filename}");
            return 1;
        }

        if ($limit) {
            $failedPurchases = array_slice($failedPurchases, 0, (int)$limit);
        }

        $this->info("Processing " . count($failedPurchases) . " failed purchases...");

        $successCount = 0;
        $failCount = 0;
        $anonymousFarmersCreated = 0;
        $errors = [];

        foreach ($failedPurchases as $index => $failedPurchase) {
            $activityId = $failedPurchase['activity_id'] ?? null;
            $this->line("Processing activity #{$activityId} (" . ($index + 1) . "/" . count($failedPurchases) . ")...");

            $result = $this->replayPurchase($failedPurchase, $notes, $replayedBy);

            if ($result['success']) {
                $successCount++;
                if ($result['anonymous_farmer_created'] ?? false) {
                    $anonymousFarmersCreated++;
                }
                $this->info("  ✓ Success: {$result['message']}");
            } else {
                $failCount++;
                $errors[] = "Activity #{$activityId}: {$result['message']}";
                $this->error("  ✗ Failed: {$result['message']}");
            }
        }

        $this->newLine();
        $this->info("Replay completed:");
        $this->info("  Total: " . count($failedPurchases));
        $this->info("  Successful: {$successCount}");
        $this->info("  Failed: {$failCount}");
        $this->info("  Anonymous farmers created: {$anonymousFarmersCreated}");

        if (!empty($errors)) {
            $this->newLine();
            $this->error("Errors:");
            foreach ($errors as $error) {
                $this->error("  - {$error}");
            }
        }

        return $failCount > 0 ? 1 : 0;
    }

    /**
     * Replay a single purchase from JSON data
     */
    private function replayPurchase($data, $notes, $replayedBy)
    {
        try {
            $activityInput = $data['activity_input'] ?? [];
            $params = $activityInput['parameters'] ?? [];

            // Extract original user_id
            $originalUserId = $params['user_id'] ?? $data['user_id'] ?? null;

            if (!$originalUserId) {
                return [
                    'success' => false,
                    'message' => 'No user_id found in activity data'
                ];
            }

            // Get original user
            $originalUser = \App\Models\User::find($originalUserId);
            if (!$originalUser) {
                return [
                    'success' => false,
                    'message' => "Original user not found (ID: {$originalUserId})"
                ];
            }

            // Handle farmer - check if we need to create anonymous farmer
            $farmerIdentifier = $params['farmer_id'] ?? $data['farmer_id'] ?? null;
            $farmerInfo = $data['farmer_info'] ?? null;
            $anonymousFarmerCreated = false;

            if (!$farmerIdentifier) {
                return [
                    'success' => false,
                    'message' => 'No farmer_id found in activity data'
                ];
            }

            // Try to find existing farmer
            $farmer = Farmer::where('identifier', $farmerIdentifier)->first();

            // If farmer not found and farmer_info indicates not_found, create anonymous farmer
            if (!$farmer && $farmerInfo && ($farmerInfo['source'] ?? null) === 'not_found') {
                $this->info("    Creating anonymous farmer for identifier: {$farmerIdentifier}");

                // Get user's agribusiness info for delegation
                $agribusiness = $originalUser->agribusiness;
                $delegationName = $agribusiness && $agribusiness->delegation
                    ? $agribusiness->delegation->delegation_name
                    : null;

                $farmer = Farmer::create([
                    'identifier' => $farmerIdentifier,
                    'lastname' => 'ANONYME',
                    'firstname' => 'PRODUCTEUR',
                    'birthday' => '1970-01-01',
                    'birth_place' => 'INCONNU',
                    'phone' => $farmerIdentifier,
                    'other_phone' => null,
                    'residence' => 'INCONNU',
                    'delegation' => $delegationName,
                    'agribusiness_id' => $agribusiness ? $agribusiness->id : null,
                    'kyc' => -2,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);

                $anonymousFarmerCreated = true;
                $this->info("    ✓ Anonymous farmer created with ID: {$farmer->id}");
            } elseif (!$farmer && $farmerInfo && ($farmerInfo['source'] ?? null) === 'monitoring_activity') {
                // Create farmer from monitoring activity data
                $this->info("    Creating farmer from monitoring activity data: {$farmerIdentifier}");

                $agribusiness = $originalUser->agribusiness;
                $delegationName = $agribusiness && $agribusiness->delegation
                    ? $agribusiness->delegation->delegation_name
                    : null;

                $farmer = Farmer::create([
                    'identifier' => $farmerIdentifier,
                    'lastname' => strtoupper($farmerInfo['lastname'] ?? 'INCONNU'),
                    'firstname' => strtoupper($farmerInfo['firstname'] ?? 'INCONNU'),
                    'birthday' => $farmerInfo['birthday'] ?? '1970-01-01',
                    'birth_place' => $farmerInfo['birth_place'] ?? 'INCONNU',
                    'phone' => $farmerInfo['phone'] ?? '0000000000',
                    'other_phone' => $farmerInfo['other_phone'] ?? null,
                    'residence' => $farmerInfo['residence'] ?? 'INCONNU',
                    'delegation' => $delegationName,
                    'agribusiness_id' => $agribusiness ? $agribusiness->id : null,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);

                $this->info("    ✓ Farmer created from monitoring activity with ID: {$farmer->id}");
            } elseif (!$farmer) {
                // Create anonymous farmer even without farmer_info
                $this->info("    Creating anonymous farmer (no farmer_info): {$farmerIdentifier}");

                $agribusiness = $originalUser->agribusiness;
                $delegationName = $agribusiness && $agribusiness->delegation
                    ? $agribusiness->delegation->delegation_name
                    : null;

                $farmer = Farmer::create([
                    'identifier' => $farmerIdentifier,
                    'lastname' => 'ANONYME',
                    'firstname' => 'PRODUCTEUR',
                    'birthday' => '1970-01-01',
                    'birth_place' => 'INCONNU',
                    'phone' => $farmerIdentifier,
                    'other_phone' => null,
                    'residence' => 'INCONNU',
                    'delegation' => $delegationName,
                    'agribusiness_id' => $agribusiness ? $agribusiness->id : null,
                    'kyc' => -2,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);

                $anonymousFarmerCreated = true;
                $this->info("    ✓ Anonymous farmer created with ID: {$farmer->id}");
            }

            // Find speculation and year
            $speculationName = $params['speculation_name'] ?? 'Cacao';
            $speculation = Speculation::where('speculation_name', $speculationName)->first();

            if (!$speculation) {
                $speculation = Speculation::where('speculation_name', 'Cacao')->first();
            }

            if (!$speculation) {
                return [
                    'success' => false,
                    'message' => 'No speculation found'
                ];
            }

            $year = Year::where('speculation_id', $speculation->id)
                ->where('state', '1')
                ->first();

            if (!$year) {
                return [
                    'success' => false,
                    'message' => "No active year found for speculation {$speculation->speculation_name}"
                ];
            }

            // Generate reference
            $reference = $this->generateReference();

            // Extract purchase data
            $posId = $params['pos_id'] ?? $originalUser->agribusiness->pos_id ?? null;
            $senderNumber = $params['sender_number'] ?? $originalUser->username_panelys ?? 'SYSTEM';
            $amountPush = floatval($params['amount_push'] ?? 0);
            $latitude = $params['latitude'] ?? null;
            $longitude = $params['longitude'] ?? null;
            $origin = $params['origin'] ?? 'OFFLINE';
            $type = $params['type'] ?? null;
            $certifications = $params['certifications'] ?? null;
            $referenceSync = $params['id'] ?? null;

            // Extract weights from activity data
            $weights = $params['weights'] ?? $data['weights'] ?? [];

            // Calculate total
            $total = 0;
            foreach ($weights as $weight) {
                $itemWeight = floatval($weight['weight'] ?? 0);
                $total += $itemWeight * $year->price;
            }

            // Smart status handling
            $purchaseStatus = $amountPush > 0 ? 'IMPAYE' : 'PAYE';

            // Create purchase
            $purchase = Purchase::create([
                'reference' => $reference,
                'farmer_id' => $farmer->id,
                'year_id' => $year->id,
                'amount_push' => $amountPush,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'origin' => $origin,
                'type' => $type,
                'status' => $purchaseStatus,
                'certifications' => $certifications,
                'reference_synchro' => $referenceSync,
                'setbc_reference' => $reference,
                'user_id' => $originalUserId,
                'created_at' => Carbon::now()->format('Ymd H:i'),
                'updated_at' => Carbon::now()->format('Ymd H:i'),
            ]);

            // Create purchase items
            $cashAmount = 0;

            foreach ($weights as $weightData) {
                $itemWeight = floatval($weightData['weight'] ?? 0);
                $itemAmount = $itemWeight * $year->price;

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'code' => $weightData['code'] ?? '',
                    'weight' => number_format($itemWeight, 2, '.', ''),
                    'amount' => $itemAmount,
                    'created_at' => Carbon::now()->format('Ymd H:i'),
                    'updated_at' => Carbon::now()->format('Ymd H:i'),
                ]);

                $cashAmount += $itemAmount;
            }

            // Update cash_amount
            if ($cashAmount > 0) {
                $finalCashAmount = $cashAmount - $amountPush;
                DB::update("UPDATE purchases SET cash_amount = ? WHERE id = ?", [$finalCashAmount, $purchase->id]);
            }

            // Create PaiementFailed if needed
            if ($amountPush > 0) {
                PaiementFailed::create([
                    'pos_id' => $posId,
                    'sender' => $senderNumber,
                    'receiver' => $farmer->phone,
                    'amount' => $amountPush,
                    'type' => $origin,
                    'reference' => $reference,
                    'reason' => 'Replay from failed activity #' . ($data['activity_id'] ?? 'unknown') . ($notes ? ': ' . $notes : ''),
                    'user_id' => $originalUserId,
                ]);

                PurchaseSms::create([
                    'reference' => $reference,
                    'purchase_id' => $purchase->id,
                    'status' => 'EN ATTENTE'
                ]);
            }

            // Update original monitoring activity if we have the ID
            if (isset($data['activity_id'])) {
                $activity = MonitoringActivity::find($data['activity_id']);
                if ($activity) {
                    $activity->update([
                        'status' => 'success',
                        'activity_output' => array_merge($activity->activity_output ?? [], [
                            'replayed_at' => now()->toDateTimeString(),
                            'replayed_by' => $replayedBy,
                            'original_user_id' => $originalUserId,
                            'replayed_success' => true,
                            'new_purchase_id' => $purchase->id,
                            'new_reference' => $reference,
                            'anonymous_farmer_created' => $anonymousFarmerCreated,
                        ])
                    ]);
                }
            }

            Log::info("JSON replay - SUCCESS", [
                'activity_id' => $data['activity_id'] ?? null,
                'purchase_id' => $purchase->id,
                'reference' => $reference,
                'farmer_id' => $farmer->id,
                'farmer_identifier' => $farmerIdentifier,
                'anonymous_farmer_created' => $anonymousFarmerCreated,
                'original_user_id' => $originalUserId,
                'replayed_by' => $replayedBy,
            ]);

            return [
                'success' => true,
                'message' => "Purchase created with reference {$reference}" . ($anonymousFarmerCreated ? ' (anonymous farmer)' : ''),
                'purchase_id' => $purchase->id,
                'anonymous_farmer_created' => $anonymousFarmerCreated,
            ];

        } catch (\Exception $e) {
            Log::error("JSON replay - FAILED", [
                'activity_id' => $data['activity_id'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => "Error: " . $e->getMessage()
            ];
        }
    }

    /**
     * Generate a unique purchase reference
     */
    private function generateReference()
    {
        return 'P-' . rand(100, 999) . '-' . substr(md5(uniqid(rand(), true)), 0, 3);
    }
}
