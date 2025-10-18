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
                            {--replayed_by= : ID of user performing the replay (for audit)}
                            {--user_id= : (Deprecated - kept for backward compatibility)}';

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
        $replayedBy = $this->option('replayed_by') ?? $this->option('user_id'); // Fallback for backward compatibility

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

            $result = $this->replayActivity($activityId, $notes, $replayedBy);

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
     *
     * @param string $activityId The monitoring activity ID to replay
     * @param string|null $notes Optional notes about the replay
     * @param string|null $replayedBy User ID of who is performing the replay (for audit trail)
     */
    private function replayActivity($activityId, $notes, $replayedBy)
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

            // IMPORTANT: Extract the ORIGINAL user_id from the activity input
            // This is the user who made the original purchase attempt
            $originalUserId = $params['user_id'] ?? null;

            // If user_id not found in parameters, try to extract from Authorization token in headers
            if (!$originalUserId) {
                $originalUserId = $this->extractUserIdFromToken($activityInput);
            }

            // If still no user_id found, use the user who is performing the replay (replayed_by)
            // This ensures the replay can proceed even if original user cannot be determined
            if (!$originalUserId && $replayedBy) {
                $originalUserId = $replayedBy;
                Log::info("Using replayed_by user as original user", [
                    'activity_id' => $activityId,
                    'replayed_by' => $replayedBy
                ]);
            }

            if (!$originalUserId) {
                return [
                    'success' => false,
                    'message' => 'No user_id found in activity parameters, authorization token, or replayed_by parameter. Cannot determine user.'
                ];
            }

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
                // Create anonymous farmer when not found
                Log::info("Creating anonymous farmer", [
                    'activity_id' => $activityId,
                    'farmer_identifier' => $farmerIdentifier
                ]);

                $farmer = Farmer::create([
                    'id' => $farmerIdentifier,
                    'identifier' => $farmerIdentifier,
                    'phone' => $farmerIdentifier,
                    'firstname' => 'Anonymous',
                    'lastname' => 'Farmer',
                    'kyc' => -2,
                ]);

                Log::info("Anonymous farmer created successfully", [
                    'activity_id' => $activityId,
                    'farmer_id' => $farmer->id
                ]);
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

            // Get the ORIGINAL user (from the failed activity)
            $originalUser = \App\Models\User::find($originalUserId);
            if (!$originalUser) {
                return [
                    'success' => false,
                    'message' => "Original user not found (ID: {$originalUserId})"
                ];
            }

            // Extract purchase data
            // Get pos_id and sender from original user's agribusiness relationship
            $posId = $params['pos_id'] ?? $originalUser->agribusiness->pos_id ?? null;
            $senderNumber = $params['sender_number'] ?? $originalUser->username_panelys ?? 'SYSTEM';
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

            // Create purchase with ORIGINAL user_id (using actual table columns)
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
                'user_id' => $originalUserId, // Use ORIGINAL user_id from activity
                'created_at' => Carbon::now()->format('Ymd H:i'),
                'updated_at' => Carbon::now()->format('Ymd H:i'),
            ]);

            // Create purchase items (sacs)
            // PurchaseItem columns: purchase_id, code, weight, amount
            // Items can be in 'items' array or 'weights' JSON string
            $items = $params['items'] ?? [];

            // If items is empty, try to get from 'weights' (which is a JSON string)
            if (empty($items) && isset($params['weights'])) {
                $weightsJson = $params['weights'];
                $weightsStringLength = is_string($weightsJson) ? strlen($weightsJson) : 'N/A';
                $isTruncated = false;
                $jsonError = null;

                // If weights is a string, decode it (handle double encoding)
                if (is_string($weightsJson)) {
                    // Check if JSON appears truncated (ends with incomplete structure)
                    if (substr($weightsJson, -3) === '..."' || substr($weightsJson, -2) === '..' || !in_array(substr($weightsJson, -1), [']', '}'])) {
                        $isTruncated = true;
                        Log::warning("Weights JSON appears truncated", [
                            'activity_id' => $activityId,
                            'string_length' => $weightsStringLength,
                            'last_20_chars' => substr($weightsJson, -20)
                        ]);
                    }

                    // First decode attempt
                    $items = json_decode($weightsJson, true);

                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $jsonError = json_last_error_msg();
                        Log::error("First JSON decode failed", [
                            'activity_id' => $activityId,
                            'error' => $jsonError,
                            'string_length' => $weightsStringLength,
                            'first_50_chars' => substr($weightsJson, 0, 50),
                            'last_50_chars' => substr($weightsJson, -50)
                        ]);
                    }

                    // Check if it's double-encoded (result is still a string)
                    if (is_string($items)) {
                        Log::info("Detected double-encoded JSON, attempting second decode", [
                            'activity_id' => $activityId
                        ]);

                        $items = json_decode($items, true);

                        if (json_last_error() !== JSON_ERROR_NONE) {
                            $jsonError = json_last_error_msg();
                            Log::error("Second JSON decode failed", [
                                'activity_id' => $activityId,
                                'error' => $jsonError
                            ]);
                            $items = [];
                        }
                    } elseif (!is_array($items)) {
                        Log::warning("JSON decode did not return array", [
                            'activity_id' => $activityId,
                            'result_type' => gettype($items)
                        ]);
                        $items = [];
                    }
                } else {
                    $items = $weightsJson;
                }

                Log::info("Decoded weights for replay", [
                    'activity_id' => $activityId,
                    'weights_string_length' => $weightsStringLength,
                    'is_truncated' => $isTruncated,
                    'json_valid' => $jsonError === null,
                    'json_error' => $jsonError,
                    'items_count' => is_array($items) ? count($items) : 0,
                    'first_item' => is_array($items) && !empty($items) ? $items[0] : null,
                    'last_item' => is_array($items) && !empty($items) ? end($items) : null
                ]);
            }

            // Use amount_cash from params if available (more reliable than calculating from items)
            $cashAmount = floatval($params['amount_cash'] ?? 0);

            // Create purchase items from decoded weights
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
            }

            // If no items were created but we have amount_cash, try to find items from other sources
            if (empty($items) && $cashAmount > 0) {
                // Try to find items from the original failed purchase if it exists
                $originalPurchaseHash = $params['purchase_hash'] ?? null;
                $recoveredItems = [];

                if ($originalPurchaseHash) {
                    // Strategy 1: Try to find a purchase with matching hash
                    $existingPurchase = Purchase::where('reference_synchro', 'like', '%' . $originalPurchaseHash . '%')
                        ->orWhere('setbc_reference', 'like', '%' . $originalPurchaseHash . '%')
                        ->first();

                    if ($existingPurchase) {
                        // Get items from the existing purchase
                        $existingItems = PurchaseItem::where('purchase_id', $existingPurchase->id)->get();

                        foreach ($existingItems as $item) {
                            PurchaseItem::create([
                                'purchase_id' => $purchase->id,
                                'code' => $item->code,
                                'weight' => $item->weight,
                                'amount' => $item->amount,
                                'created_at' => Carbon::now()->format('Ymd H:i'),
                                'updated_at' => Carbon::now()->format('Ymd H:i'),
                            ]);
                            $recoveredItems[] = [
                                'weight' => $item->weight,
                                'code' => $item->code
                            ];
                        }

                        if (!empty($recoveredItems)) {
                            Log::info("Recovered purchase items from existing purchase", [
                                'activity_id' => $activityId,
                                'purchase_id' => $purchase->id,
                                'source_purchase_id' => $existingPurchase->id,
                                'items_count' => count($recoveredItems)
                            ]);
                        }
                    }
                }

                // Strategy 2: If still no items, try to decode the truncated JSON partially
                if (empty($recoveredItems) && isset($params['weights'])) {
                    $truncatedJson = $params['weights'];

                    // Try to fix truncated JSON by completing it
                    if (is_string($truncatedJson) && str_ends_with($truncatedJson, '...')) {
                        // Remove the ... and try to close the JSON properly
                        $fixed = rtrim($truncatedJson, '.');
                        $fixed = rtrim($fixed, '.');
                        $fixed = rtrim($fixed, '.');

                        // Count opening brackets to determine what's missing
                        $openBrackets = substr_count($fixed, '[') - substr_count($fixed, ']');
                        $openBraces = substr_count($fixed, '{') - substr_count($fixed, '}');

                        // Add closing brackets/braces
                        for ($i = 0; $i < $openBraces; $i++) {
                            $fixed .= '}';
                        }
                        for ($i = 0; $i < $openBrackets; $i++) {
                            $fixed .= ']';
                        }

                        // Try to decode the fixed JSON
                        $partialItems = json_decode($fixed, true);

                        if (is_array($partialItems) && !empty($partialItems)) {
                            // We recovered some items!
                            foreach ($partialItems as $item) {
                                if (isset($item['weight']) && isset($item['code'])) {
                                    PurchaseItem::create([
                                        'purchase_id' => $purchase->id,
                                        'code' => $item['code'],
                                        'weight' => number_format(floatval($item['weight']), 2, '.', ''),
                                        'amount' => floatval($item['weight']) * $year->price,
                                        'created_at' => Carbon::now()->format('Ymd H:i'),
                                        'updated_at' => Carbon::now()->format('Ymd H:i'),
                                    ]);
                                    $recoveredItems[] = $item;
                                }
                            }

                            Log::info("Recovered partial items from truncated JSON", [
                                'activity_id' => $activityId,
                                'purchase_id' => $purchase->id,
                                'partial_items_count' => count($recoveredItems),
                                'total_amount_calculated' => count($recoveredItems) * floatval($partialItems[0]['weight'] ?? 0) * $year->price,
                                'expected_amount' => $cashAmount
                            ]);
                        }
                    }
                }

                // If still no items recovered, create a summary item
                if (empty($recoveredItems)) {
                    // Calculate approximate weight from amount
                    $estimatedWeight = $cashAmount / $year->price;

                    PurchaseItem::create([
                        'purchase_id' => $purchase->id,
                        'code' => 'REPLAY-' . $reference,
                        'weight' => number_format($estimatedWeight, 2, '.', ''),
                        'amount' => $cashAmount,
                        'created_at' => Carbon::now()->format('Ymd H:i'),
                        'updated_at' => Carbon::now()->format('Ymd H:i'),
                    ]);

                    Log::info("Created summary purchase item (weights data unavailable and no source found)", [
                        'activity_id' => $activityId,
                        'purchase_id' => $purchase->id,
                        'estimated_weight' => $estimatedWeight,
                        'amount' => $cashAmount,
                        'purchase_hash' => $originalPurchaseHash
                    ]);
                }
            }

            // Update cash_amount (use from params if available, otherwise calculate)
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
                    'user_id' => $originalUserId, // Use original user_id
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
                    'replayed_by' => $replayedBy, // Track who performed the replay
                    'original_user_id' => $originalUserId, // Track original user
                    'replayed_success' => true,
                    'new_purchase_id' => $purchase->id,
                    'new_reference' => $reference,
                ])
            ]);

            // Create success monitoring activity
            MonitoringActivity::create([
                'user_id' => $originalUserId, // Use original user_id
                'activity_type' => 'REPLAY_SUCCESS',
                'activity_input' => [
                    'original_activity_id' => $activity->id,
                    'path' => $activity->activity_input['path'] ?? '',
                    'replayed_by' => $replayedBy, // Track who performed the replay
                    'original_user_id' => $originalUserId, // Track original user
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
                'original_user_id' => $originalUserId,
                'replayed_by' => $replayedBy,
                'amount_push' => $amountPush,
                'total_amount' => $total,
                'status' => $purchaseStatus,
            ]);

            return [
                'success' => true,
                'message' => "Purchase created successfully with reference {$reference} (original user: {$originalUser->name})",
                'purchase_id' => $purchase->id,
            ];

        } catch (\Exception $e) {
            Log::error("Command replay - FAILED", [
                'activity_id' => $activityId,
                'replayed_by' => $replayedBy,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Create monitoring activity for replay failure
            try {
                // Try to get original user_id for the monitoring activity
                $activity = MonitoringActivity::find($activityId);
                $activityInput = $activity->activity_input ?? [];
                $params = $activityInput['parameters'] ?? $activityInput;
                $originalUserId = $params['user_id'] ?? $replayedBy;

                MonitoringActivity::create([
                    'user_id' => $originalUserId,
                    'activity_type' => 'REPLAY_FAILED',
                    'activity_input' => [
                        'original_activity_id' => $activityId,
                        'replayed_by' => $replayedBy,
                        'original_user_id' => $originalUserId,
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

    /**
     * Extract user_id from Bearer token in activity input headers
     *
     * @param array $activityInput
     * @return string|null
     */
    private function extractUserIdFromToken($activityInput)
    {
        try {
            // Check if headers exist in activity input
            $headers = $activityInput['headers'] ?? [];

            // Look for Authorization header (case-insensitive)
            $authHeader = null;
            foreach ($headers as $key => $value) {
                if (strtolower($key) === 'authorization') {
                    $authHeader = is_array($value) ? $value[0] : $value;
                    break;
                }
            }

            if (!$authHeader) {
                return null;
            }

            // Extract token from "Bearer {token}" format
            if (preg_match('/Bearer\s+(.+)/i', $authHeader, $matches)) {
                $token = $matches[1];

                // Query the oauth_access_tokens table to get user_id
                $accessToken = DB::table('oauth_access_tokens')
                    ->where('id', $token)
                    ->first();

                if ($accessToken) {
                    return $accessToken->user_id;
                }
            }

            return null;
        } catch (\Exception $e) {
            Log::warning("Failed to extract user_id from token", [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
}
