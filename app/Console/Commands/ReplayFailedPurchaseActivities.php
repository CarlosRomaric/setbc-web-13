<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\MonitoringActivity;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PaiementFailed;
use App\Models\PurchaseSms;
use App\Models\Sealed;
use App\Models\Farmer;
use App\Models\Year;
use App\Models\Speculation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ReplayFailedPurchaseActivities extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:replay-failed
                            {activity_ids* : The IDs of the monitoring activities to replay}
                            {--notes= : Optional notes about why activities are being replayed}
                            {--user_id= : ID of user performing the replay}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Replay failed purchase activities by recreating them in the database';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $activityIds = $this->argument('activity_ids');
        $notes = $this->option('notes');
        $userId = $this->option('user_id');

        if (empty($activityIds)) {
            $this->error('No activity IDs provided');
            return 1;
        }

        $this->info("Starting replay for " . count($activityIds) . " activities...");

        $successCount = 0;
        $failCount = 0;
        $errors = [];

        foreach ($activityIds as $activityId) {
            $this->line("Processing activity #{$activityId}...");

            $result = $this->replayActivity($activityId, $notes, $userId);

            if ($result['success']) {
                $successCount++;
                $this->info("  ✓ Success: {$result['message']}");
            } else {
                $failCount++;
                $errors[] = "Activity #{$activityId}: {$result['message']}";
                $this->error("  ✗ Failed: {$result['message']}");
            }
        }

        $this->newLine();
        $this->info("Replay completed:");
        $this->info("  Total: " . count($activityIds));
        $this->info("  Successful: {$successCount}");
        $this->info("  Failed: {$failCount}");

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
     * Replay a single activity
     */
    private function replayActivity($activityId, $notes, $userId)
    {
        try {
            $activity = MonitoringActivity::find($activityId);

            if (!$activity) {
                return [
                    'success' => false,
                    'message' => 'Activity not found'
                ];
            }

            // Extract parameters from activity input
            // Parameters can be directly in activity_input or nested in activity_input['parameters']
            $activityInput = $activity->activity_input ?? [];
            $params = $activityInput['parameters'] ?? $activityInput;

            // Find farmer by identifier (prioritize identifier lookup)
            $farmerIdentifier = $params['farmer_id'] ?? null;

            if (!$farmerIdentifier) {
                return [
                    'success' => false,
                    'message' => "No farmer_id found in activity parameters"
                ];
            }

            // Try to find farmer by identifier first, then by UUID
            $farmer = Farmer::where('identifier', $farmerIdentifier)->first();

            if (!$farmer) {
                // If not found by identifier, try by UUID (in case it's actually a UUID)
                $farmer = Farmer::find($farmerIdentifier);
            }

            if (!$farmer) {
                return [
                    'success' => false,
                    'message' => "Farmer not found with identifier or ID: {$farmerIdentifier}"
                ];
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

            // Get user for pos_id and sender
            $user = \App\Models\User::find($userId);
            if (!$user) {
                return [
                    'success' => false,
                    'message' => "User not found (ID: {$userId})"
                ];
            }

            // Extract purchase data
            // Get pos_id and sender from user's agribusiness relationship
            $posId = $params['pos_id'] ?? $user->agribusiness->pos_id ?? null;
            $senderNumber = $params['sender_number'] ?? $user->username_panelys ?? 'SYSTEM';
            $amountPush = floatval($params['amount_push'] ?? 0);
            $total = floatval($params['total'] ?? 0);
            $latitude = $params['latitude'] ?? null;
            $longitude = $params['longitude'] ?? null;
            $origin = $params['origin'] ?? 'OFFLINE';
            $type = $params['type'] ?? null;
            $certifications = $params['certifications'] ?? null;
            $referenceSync = $params['id'] ?? null;

            // Smart status handling
            $purchaseStatus = $amountPush > 0 ? 'IMPAYE' : 'PAYE';

            // Create purchase (using actual table columns)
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
                'user_id' => $userId,
                'created_at' => Carbon::now()->format('Ymd H:i'),
                'updated_at' => Carbon::now()->format('Ymd H:i'),
            ]);

            // Create purchase items (sacs)
            // PurchaseItem columns: purchase_id, code, weight, amount
            $items = $params['items'] ?? [];
            $cashAmount = 0; // Will be calculated as total - amount_push

            foreach ($items as $itemData) {
                $itemWeight = floatval($itemData['weight'] ?? 0);
                $itemAmount = floatval($itemData['amount'] ?? ($itemWeight * $year->price));

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'code' => $itemData['qr_code'] ?? $itemData['code'] ?? '',
                    'weight' => number_format($itemWeight, 2, '.', ''),
                    'amount' => $itemAmount,
                    'created_at' => Carbon::now()->format('Ymd H:i'),
                    'updated_at' => Carbon::now()->format('Ymd H:i'),
                ]);

                $cashAmount += $itemAmount;
            }

            // Update cash_amount (total - amount_push)
            if ($cashAmount > 0) {
                $finalCashAmount = $cashAmount - $amountPush;
                DB::update("UPDATE purchases SET cash_amount = ? WHERE id = ?", [$finalCashAmount, $purchase->id]);
            }

            // Only create PaiementFailed if amount_push > 0
            if ($amountPush > 0) {
                PaiementFailed::create([
                    'pos_id' => $posId,
                    'sender' => $senderNumber,
                    'receiver' => $farmer->phone,
                    'amount' => $amountPush,
                    'type' => $origin,
                    'reference' => $reference,
                    'reason' => 'Replay from failed activity #' . $activity->id . ($notes ? ': ' . $notes : ''),
                    'user_id' => $userId,
                ]);

                PurchaseSms::create([
                    'reference' => $reference,
                    'purchase_id' => $purchase->id,
                    'status' => 'EN ATTENTE'
                ]);
            }

            // Update original monitoring activity status to 'success' after successful replay
            // Valid statuses: 'success', 'failed', 'pending'
            $activity->update([
                'status' => 'success',
                'activity_output' => array_merge($activity->activity_output ?? [], [
                    'replayed_at' => now()->toDateTimeString(),
                    'replayed_by' => $userId,
                    'replayed_success' => true,
                    'new_purchase_id' => $purchase->id,
                    'new_reference' => $reference,
                ])
            ]);

            // Create success monitoring activity
            MonitoringActivity::create([
                'user_id' => $userId,
                'activity_type' => 'REPLAY_SUCCESS',
                'activity_input' => [
                    'original_activity_id' => $activity->id,
                    'path' => $activity->activity_input['path'] ?? '',
                    'replayed_by' => $userId,
                    'replayed_at' => now()->toDateTimeString(),
                    'notes' => $notes
                ],
                'activity_output' => [
                    'purchase_id' => $purchase->id,
                    'reference' => $reference,
                    'farmer_id' => $farmer->id,
                    'total_amount' => $total,
                ],
                'status' => 'success',
                'departement' => $activity->departement,
                'agribusiness_id' => $activity->agribusiness_id,
            ]);

            Log::info("Command replay - SUCCESS", [
                'activity_id' => $activity->id,
                'purchase_id' => $purchase->id,
                'reference' => $reference,
                'farmer_id' => $farmer->id,
                'amount_push' => $amountPush,
                'total_amount' => $total,
                'status' => $purchaseStatus,
            ]);

            return [
                'success' => true,
                'message' => "Purchase created successfully with reference {$reference}",
                'purchase_id' => $purchase->id,
            ];

        } catch (\Exception $e) {
            Log::error("Command replay - FAILED", [
                'activity_id' => $activityId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Create monitoring activity for replay failure
            try {
                MonitoringActivity::create([
                    'user_id' => $userId,
                    'activity_type' => 'REPLAY_FAILED',
                    'activity_input' => [
                        'original_activity_id' => $activityId,
                        'replayed_by' => $userId,
                        'replayed_at' => now()->toDateTimeString(),
                        'notes' => $notes
                    ],
                    'activity_output' => [
                        'error' => $e->getMessage(),
                    ],
                    'status' => 'failed',
                ]);
            } catch (\Exception $monitoringError) {
                // Ignore monitoring errors
            }

            return [
                'success' => false,
                'message' => "Database error: " . $e->getMessage()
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
