<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Textarea;
use App\Models\User;
use App\Models\MonitoringActivity;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PaiementFailed;
use App\Models\PurchaseSms;
use App\Models\Sealed;
use App\Models\Farmer;
use App\Models\Year;
use App\Models\Speculation;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ReplayFailedPurchaseActivity extends Action
{
    use InteractsWithQueue, Queueable;

    /**
     * The displayable name of the action.
     *
     * @var string
     */
    public $name = 'Replay Failed Purchase';

    /**
     * The number of models that should be included in each chunk.
     * Set to 1 to process records one at a time to prevent memory issues
     *
     * @var int
     */
    public static $chunkCount = 1;

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $totalCount = $models->count();
        $successCount = 0;
        $failCount = 0;
        $errors = [];

        Log::info("Replay action - Starting batch replay", [
            'total_activities' => $totalCount,
            'replayed_by' => auth()->user()->id ?? 'unknown',
        ]);

        foreach ($models as $activity) {
            // Log each activity being processed
            Log::info("Replay action - Processing activity", [
                'activity_id' => $activity->id,
                'status' => $activity->status,
                'activity_type' => $activity->activity_type ?? 'unknown',
                'path' => $activity->activity_input['path'] ?? 'no path',
            ]);

            // 1. Validate activity is replayable
            if ($activity->status !== 'failed') {
                $errorMsg = "Only failed activities can be replayed (current status: {$activity->status})";
                $errors[] = "Activity #{$activity->id}: {$errorMsg}";
                $failCount++;
                Log::warning("Replay action - Validation failed", [
                    'activity_id' => $activity->id,
                    'reason' => 'wrong_status',
                    'current_status' => $activity->status
                ]);
                continue;
            }

            $path = $activity->activity_input['path'] ?? '';
            if (!str_contains($path, 'purchase/sms/store') && !str_contains($path, 'purchase/store')) {
                $errorMsg = "This activity type is not supported for replay (path: {$path})";
                $errors[] = "Activity #{$activity->id}: {$errorMsg}";
                $failCount++;
                Log::warning("Replay action - Validation failed", [
                    'activity_id' => $activity->id,
                    'reason' => 'unsupported_path',
                    'path' => $path
                ]);
                continue;
            }

            // 2. Extract request parameters
            $params = $activity->activity_input['parameters'] ?? [];

            if (empty($params)) {
                $errorMsg = "No parameters found in activity input";
                $errors[] = "Activity #{$activity->id}: {$errorMsg}";
                $failCount++;
                Log::warning("Replay action - Validation failed", [
                    'activity_id' => $activity->id,
                    'reason' => 'no_parameters',
                    'activity_input' => $activity->activity_input
                ]);
                continue;
            }

            // 3. Calculate Redis hash key using same CRC32 logic
            try {
                $hashKey = $this->calculateRedisHashKey($params);

                // 4. Delete Redis key to allow replay
                $deleted = Redis::del($hashKey);
                Log::info("Replay action - Deleted Redis key", [
                    'key' => $hashKey,
                    'deleted' => $deleted,
                    'activity_id' => $activity->id
                ]);
            } catch (\Exception $e) {
                Log::warning("Failed to delete Redis key for replay", [
                    'activity_id' => $activity->id,
                    'error' => $e->getMessage()
                ]);
                // Continue anyway - the key might not exist
            }

            // 5. Modify request to avoid device-side duplicate detection
            $params['purchase_hash'] = $this->generateNewHash();
            $params['replayed_at'] = now()->toIso8601String();
            $params['original_activity_id'] = $activity->id;
            if ($fields->get('notes')) {
                $params['replay_notes'] = $fields->get('notes');
            }

            // 6. Get original user
            $userId = $params['user_id'] ?? $activity->user_id;
            $user = User::find($userId);

            if (!$user) {
                $errors[] = "Activity #{$activity->id}: Original user not found (ID: {$userId})";
                $failCount++;
                continue;
            }

            // 7. Check amount_push to determine replay strategy
            $amountPush = (int) ($params['amount_push'] ?? 0);

            if ($amountPush > 0) {
                // For purchases with payment, use direct database insertion
                try {
                    set_time_limit(60); // Give each replay 60 seconds max

                    $result = $this->replayDirectDatabaseInsertion($activity, $params, $user, $fields);

                    if ($result['success']) {
                        $successCount++;
                        Log::info("Replay batch progress", [
                            'activity_id' => $activity->id,
                            'progress' => "{$successCount}/{$totalCount}",
                            'status' => 'success'
                        ]);
                    } else {
                        $errorMsg = $result['message'];
                        $errors[] = "Activity #{$activity->id}: " . $errorMsg;
                        $failCount++;
                        Log::warning("Replay batch progress", [
                            'activity_id' => $activity->id,
                            'progress' => "{$failCount}/{$totalCount}",
                            'status' => 'failed',
                            'error' => $errorMsg
                        ]);
                    }
                } catch (\Exception $e) {
                    $errorMsg = $e->getMessage();
                    Log::error('Replay action - DATABASE INSERTION EXCEPTION', [
                        'activity_id' => $activity->id,
                        'exception_class' => get_class($e),
                        'error_message' => $errorMsg,
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                    ]);
                    $errors[] = "Activity #{$activity->id}: Exception - " . $errorMsg;
                    $failCount++;
                }
                continue; // Skip API call for this activity
            }

            // 8. For purchases without payment (amount_push = 0), create token and make internal API call
            try {
                $token = $user->createToken('replay-action-' . time())->accessToken;
            } catch (\Exception $e) {
                $errors[] = "Activity #{$activity->id}: Failed to create auth token: " . $e->getMessage();
                $failCount++;
                continue;
            }

            // 9. Make internal API call directly to the controller
            try {
                $cleanPath = ltrim($path, '/');

                Log::info("Replay action - Making internal API call", [
                    'original_path' => $path,
                    'activity_id' => $activity->id,
                    'note' => 'Calling API controller directly'
                ]);

                // Log detailed request information
                Log::info("Replay action - Request details", [
                    'activity_id' => $activity->id,
                    'path' => $path,
                    'method' => 'POST',
                    'user_id' => $userId,
                    'farmer_id' => $params['farmer_id'] ?? null,
                    'amount_push' => $params['amount_push'] ?? null,
                    'weights_count' => count($params['weights'] ?? []),
                    'request_payload' => $params,
                    'replayed_by' => auth()->user()->id,
                    'replayed_by_name' => auth()->user()->firstname . ' ' . auth()->user()->lastname,
                    'replay_notes' => $fields->get('notes'),
                    'timestamp' => now()->toDateTimeString()
                ]);

                // Create internal request
                $request = \Illuminate\Http\Request::create(
                    '/' . $cleanPath,
                    'POST',
                    $params,
                    [], // cookies
                    [], // files
                    [
                        'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
                        'HTTP_ACCEPT' => 'application/json',
                        'HTTP_CONTENT_TYPE' => 'application/json',
                        'HTTP_X_REPLAY_ACTION' => 'true',
                    ]
                );

                // Dispatch the request through the application
                $response = app()->handle($request);

                // Get response data
                $statusCode = $response->getStatusCode();
                $responseContent = $response->getContent();
                $responseData = json_decode($responseContent, true);

                // Clear any pending PDO statements to prevent ODBC "Function sequence error"
                // This is necessary because app()->handle() may leave active cursors
                try {
                    DB::disconnect();
                    DB::reconnect();
                } catch (\Exception $e) {
                    Log::debug("Could not reconnect database (non-critical)", ['error' => $e->getMessage()]);
                }

                // Log detailed response information
                Log::info("Replay action - Response details", [
                    'activity_id' => $activity->id,
                    'status_code' => $statusCode,
                    'success' => $statusCode >= 200 && $statusCode < 300,
                    'response_body' => $responseData,
                    'timestamp' => now()->toDateTimeString()
                ]);

                // 9. Log replay result
                if ($statusCode >= 200 && $statusCode < 300) {
                    // Wrap updates in try-catch to handle ODBC "Function sequence error"
                    // This error happens after successful replay on SQL Server/ODBC
                    try {
                        // Update original activity status to success
                        $activity->update([
                            'status' => 'success',
                            'activity_output' => array_merge(
                                $activity->activity_output ?? [],
                                [
                                    'replayed_at' => now()->toDateTimeString(),
                                    'replayed_by' => auth()->user()->id,
                                    'replay_response' => $responseData
                                ]
                            )
                        ]);
                    } catch (\PDOException $e) {
                        // Log but don't fail - the purchase was already created successfully
                        Log::warning("Could not update monitoring activity (purchase was created successfully)", [
                            'activity_id' => $activity->id,
                            'error' => $e->getMessage()
                        ]);
                    }

                    // Create new monitoring activity for the replay
                    try {
                        MonitoringActivity::create([
                        'user_id' => $userId,
                        'activity_type' => 'REPLAY_SUCCESS',
                        'activity_input' => [
                            'original_activity_id' => $activity->id,
                            'path' => $path,
                            'replayed_by' => auth()->user()->id,
                            'replayed_at' => now()->toDateTimeString(),
                            'notes' => $fields->get('notes')
                        ],
                        'activity_output' => $responseData,
                        'status' => 'success',
                        'departement' => $activity->departement,
                        'agribusiness_id' => $activity->agribusiness_id,
                    ]);
                    } catch (\PDOException $e) {
                        // Log but don't fail - the purchase was already created successfully
                        Log::warning("Could not create REPLAY_SUCCESS monitoring activity (purchase was created successfully)", [
                            'activity_id' => $activity->id,
                            'error' => $e->getMessage()
                        ]);
                    }

                    $successCount++;

                    Log::info("Replay action - SUCCESS", [
                        'activity_id' => $activity->id,
                        'original_status' => 'failed',
                        'new_status' => 'success',
                        'response_status' => $statusCode,
                        'response_message' => $responseData['message'] ?? null,
                        'response_data' => $responseData['data'] ?? null,
                        'timestamp' => now()->toDateTimeString()
                    ]);
                } else {
                    try {
                        MonitoringActivity::create([
                        'user_id' => $userId,
                        'activity_type' => 'REPLAY_FAILED',
                        'activity_input' => [
                            'original_activity_id' => $activity->id,
                            'path' => $path,
                            'replayed_by' => auth()->user()->id,
                            'replayed_at' => now()->toDateTimeString(),
                            'notes' => $fields->get('notes')
                        ],
                        'activity_output' => [
                            'status_code' => $statusCode,
                            'body' => $responseContent
                        ],
                        'status' => 'failed',
                        'departement' => $activity->departement,
                        'agribusiness_id' => $activity->agribusiness_id,
                    ]);
                    } catch (\PDOException $e) {
                        Log::warning("Could not create REPLAY_FAILED monitoring activity", [
                            'activity_id' => $activity->id,
                            'error' => $e->getMessage()
                        ]);
                    }

                    $errors[] = "Activity #{$activity->id}: API call failed - " . $responseContent;
                    $failCount++;

                    Log::error("Replay action - FAILED", [
                        'activity_id' => $activity->id,
                        'status_code' => $statusCode,
                        'error_body' => $responseContent,
                        'error_json' => $responseData,
                        'original_request' => [
                            'path' => $path,
                            'farmer_id' => $params['farmer_id'] ?? null,
                            'amount_push' => $params['amount_push'] ?? null,
                            'user_id' => $userId
                        ],
                        'replayed_by' => auth()->user()->id,
                        'timestamp' => now()->toDateTimeString()
                    ]);
                }

            } catch (\Exception $e) {
                Log::error('Replay action - EXCEPTION', [
                    'activity_id' => $activity->id,
                    'exception_class' => get_class($e),
                    'error_message' => $e->getMessage(),
                    'error_code' => $e->getCode(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                    'original_request' => [
                        'path' => $path ?? null,
                        'farmer_id' => $params['farmer_id'] ?? null,
                        'amount_push' => $params['amount_push'] ?? null,
                        'user_id' => $userId
                    ],
                    'replayed_by' => auth()->user()->id,
                    'timestamp' => now()->toDateTimeString()
                ]);

                $errors[] = "Activity #{$activity->id}: Exception - " . $e->getMessage();
                $failCount++;
            }
        }

        // Log final batch results
        Log::info("Replay action - Batch replay completed", [
            'total_activities' => $totalCount,
            'successful' => $successCount,
            'failed' => $failCount,
            'replayed_by' => auth()->user()->id ?? 'unknown',
        ]);

        // Return appropriate message
        if ($totalCount === 0) {
            return Action::danger("No activities were selected for replay.");
        }

        if ($successCount > 0 && $failCount === 0) {
            return Action::message("{$successCount} of {$totalCount} purchase(s) replayed successfully!");
        } elseif ($successCount > 0 && $failCount > 0) {
            $errorSummary = count($errors) > 3 ? implode('; ', array_slice($errors, 0, 3)) . "... (and " . (count($errors) - 3) . " more)" : implode('; ', $errors);
            return Action::danger("{$successCount} succeeded, {$failCount} failed out of {$totalCount}. First errors: " . $errorSummary);
        } else {
            if (empty($errors)) {
                return Action::danger("All {$totalCount} replays failed. Check logs for details (no error messages captured).");
            }
            $errorSummary = count($errors) > 3 ? implode('; ', array_slice($errors, 0, 3)) . "... (and " . (count($errors) - 3) . " more)" : implode('; ', $errors);
            return Action::danger("All {$totalCount} replays failed. Errors: " . $errorSummary);
        }
    }

    /**
     * Calculate Redis hash key using same CRC32 logic as middleware
     *
     * @param array $params
     * @return string
     */
    private function calculateRedisHashKey(array $params)
    {
        $weights = $params['weights'] ?? [];
        $transformedWeights = [];

        foreach ($weights as $weight) {
            $transformedWeights[] = [
                'c' => $weight['code'] ?? '',
                'w' => (int)($weight['weight'] ?? 0)
            ];
        }

        $obj = [
            'w' => $transformedWeights,
            'farmer_id' => $params['farmer_id'] ?? '',
            'user_id' => $params['user_id'] ?? '',
        ];

        $jsonString = json_encode($obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $crc = $this->calculateCrc32($jsonString);
        $hash = sprintf('%08x', $crc & 0xFFFFFFFF);

        return "hash:" . $hash;
    }

    /**
     * Calculate CRC32 using same algorithm as middleware
     *
     * @param string $input
     * @return int
     */
    private function calculateCrc32($input)
    {
        $crcTable = $this->generateCrcTable();
        $crc = 0xFFFFFFFF;
        $bytes = unpack('C*', $input);

        foreach ($bytes as $b) {
            $crc = $crcTable[($crc ^ $b) & 0xFF] ^ ($crc >> 8);
        }

        return $crc ^ 0xFFFFFFFF;
    }

    /**
     * Generate CRC table
     *
     * @return array
     */
    private function generateCrcTable()
    {
        $polynomial = 0xEDB88320;
        $table = [];

        for ($i = 0; $i < 256; $i++) {
            $c = $i;
            for ($j = 0; $j < 8; $j++) {
                if (($c & 1) != 0) {
                    $c = $polynomial ^ ($c >> 1);
                } else {
                    $c = $c >> 1;
                }
            }
            $table[$i] = $c;
        }

        return $table;
    }

    /**
     * Generate a new unique hash
     *
     * @return string
     */
    private function generateNewHash()
    {
        return substr(md5(uniqid(rand(), true)), 0, 8);
    }

    /**
     * Replay purchase by direct database insertion (for amount_push > 0)
     *
     * @param MonitoringActivity $activity
     * @param array $params
     * @param User $user
     * @param ActionFields $fields
     * @return array
     */
    private function replayDirectDatabaseInsertion($activity, $params, $user, $fields)
    {
        Log::info("Replay action - Using direct database insertion", [
            'activity_id' => $activity->id,
            'farmer_id' => $params['farmer_id'] ?? null,
            'amount_push' => $params['amount_push'] ?? null,
            'note' => 'Inserting purchase directly to database with failed payment'
        ]);

        // Check if there's already an active transaction (MSSQL doesn't support nested transactions)
        $transactionLevel = DB::transactionLevel();
        $startedTransaction = false;

        try {
            // Only start transaction if not already in one
            if ($transactionLevel === 0) {
                DB::beginTransaction();
                $startedTransaction = true;
            }
            // 1. Find farmer
            $farmerId = $params['farmer_id'] ?? null;
            $farmer = Farmer::where('identifier', $farmerId)
                ->orWhere('id', $farmerId)
                ->first();

            if (!$farmer) {
                if ($startedTransaction) {
                    DB::rollBack();
                }
                return [
                    'success' => false,
                    'message' => "Farmer not found (ID: {$farmerId})"
                ];
            }

            // 2. Find speculation and year
            $speculationName = $params['speculation_name'] ?? 'Cacao';
            $speculation = Speculation::where('speculation_name', $speculationName)->first();

            if (!$speculation) {
                $speculation = Speculation::where('speculation_name', 'Cacao')->first();
            }

            if (!$speculation) {
                if ($startedTransaction) {
                    DB::rollBack();
                }
                return [
                    'success' => false,
                    'message' => "No speculation found"
                ];
            }

            $year = Year::where('speculation_id', $speculation->id)
                ->where('state', '1')
                ->first();

            if (!$year) {
                if ($startedTransaction) {
                    DB::rollBack();
                }
                return [
                    'success' => false,
                    'message' => "No active year found for speculation {$speculation->speculation_name}"
                ];
            }

            // 3. Generate reference
            $reference = $this->generateReference();

            // 4. Create purchase
            $amountPush = (int) ($params['amount_push'] ?? 0);
            $createdAt = isset($params['created_at']) ? $this->parseDateString($params['created_at']) : Carbon::now();
            $updatedAt = isset($params['updated_at']) ? $this->parseDateString($params['updated_at']) : Carbon::now();

            $purchase = Purchase::create([
                'reference' => $reference,
                'reference_synchro' => $params['id'] ?? null,
                'farmer_id' => $farmer->id,
                'user_id' => $user->id,
                'amount_push' => $amountPush,
                'latitude' => $params['latitude'] ?? null,
                'longitude' => $params['longitude'] ?? null,
                'origin' => $params['origin'] ?? 'OFFLINE',
                'type' => $params['type'] ?? 'INDIVIDUELLE',
                'year_id' => $year->id,
                'certifications' => $params['certifications'] ?? null,
                'status' => 'IMPAYE',
                'setbc_reference' => $reference,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            // 5. Create purchase items and sealed items
            $total = 0;
            $weights = $params['weights'] ?? [];

            foreach ($weights as $item) {
                $weight = (float) ($item['weight'] ?? 0);
                $code = $item['code'] ?? '';
                $itemAmount = $year->price * $weight;
                $total += $itemAmount;

                $purchaseItem = PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'code' => $code,
                    'weight' => number_format($weight, 2, '.', ''),
                    'amount' => $itemAmount
                ]);

                // Create sealed item for traceability
                $this->createSealedItem($user, $code, $purchaseItem);
            }

            // 6. Update cash_amount
            $cashAmount = $total - $amountPush;
            $purchase->update(['cash_amount' => $cashAmount]);

            // 7. Create PaiementFailed record
            $posId = $user->agribusiness->pos_id ?? '';
            $senderNumber = $user->username_panelys ?? '';

            PaiementFailed::create([
                'pos_id' => $posId,
                'sender' => $senderNumber,
                'receiver' => $farmer->phone,
                'amount' => $amountPush,
                'type' => $params['origin'] ?? 'OFFLINE',
                'reference' => $reference,
                'reason' => 'Replay from failed activity #' . $activity->id . ($fields->get('notes') ? ': ' . $fields->get('notes') : ''),
                'user_id' => $user->id,
            ]);

            // 8. Create PurchaseSms record
            PurchaseSms::create([
                'reference' => $reference,
                'purchase_id' => $purchase->id,
                'status' => 'EN ATTENTE'
            ]);

            // 9. Update monitoring activity to success
            $activity->update([
                'status' => 'success',
                'activity_output' => array_merge(
                    $activity->activity_output ?? [],
                    [
                        'replayed_at' => now()->toDateTimeString(),
                        'replayed_by' => auth()->user()->id,
                        'replay_method' => 'direct_database_insertion',
                        'purchase_id' => $purchase->id,
                        'purchase_reference' => $reference,
                        'purchase_status' => 'IMPAYE',
                        'payment_failed_created' => true,
                    ]
                )
            ]);

            // 10. Create monitoring activity for replay success
            MonitoringActivity::create([
                'user_id' => $user->id,
                'activity_type' => 'REPLAY_SUCCESS',
                'activity_input' => [
                    'original_activity_id' => $activity->id,
                    'path' => $activity->activity_input['path'] ?? '',
                    'replayed_by' => auth()->user()->id,
                    'replayed_at' => now()->toDateTimeString(),
                    'replay_method' => 'direct_database_insertion',
                    'notes' => $fields->get('notes')
                ],
                'activity_output' => [
                    'purchase_id' => $purchase->id,
                    'reference' => $reference,
                    'status' => 'IMPAYE',
                    'farmer_id' => $farmer->id,
                    'amount_push' => $amountPush,
                    'total_amount' => $total,
                ],
                'status' => 'success',
                'departement' => $activity->departement,
                'agribusiness_id' => $activity->agribusiness_id,
            ]);

            // Only commit if we started the transaction
            if ($startedTransaction) {
                DB::commit();
            }

            Log::info("Replay action - DATABASE INSERTION SUCCESS", [
                'activity_id' => $activity->id,
                'purchase_id' => $purchase->id,
                'reference' => $reference,
                'farmer_id' => $farmer->id,
                'amount_push' => $amountPush,
                'total_amount' => $total,
                'status' => 'IMPAYE',
            ]);

            return [
                'success' => true,
                'message' => "Purchase created successfully with reference {$reference}",
                'purchase_id' => $purchase->id,
            ];

        } catch (\Exception $e) {
            // Only rollback if we started the transaction
            if ($startedTransaction) {
                DB::rollBack();
            }

            Log::error("Replay action - DATABASE INSERTION FAILED", [
                'activity_id' => $activity->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Create monitoring activity for replay failure
            MonitoringActivity::create([
                'user_id' => $user->id,
                'activity_type' => 'REPLAY_FAILED',
                'activity_input' => [
                    'original_activity_id' => $activity->id,
                    'path' => $activity->activity_input['path'] ?? '',
                    'replayed_by' => auth()->user()->id,
                    'replayed_at' => now()->toDateTimeString(),
                    'replay_method' => 'direct_database_insertion',
                    'notes' => $fields->get('notes')
                ],
                'activity_output' => [
                    'error' => $e->getMessage(),
                ],
                'status' => 'failed',
                'departement' => $activity->departement,
                'agribusiness_id' => $activity->agribusiness_id,
            ]);

            return [
                'success' => false,
                'message' => "Database error: " . $e->getMessage()
            ];
        }
    }

    /**
     * Generate a unique purchase reference
     *
     * @return string
     */
    private function generateReference()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(100, 999);
        $code = "P-{$firstPrefix}-{$secondPrefix}";

        // Check if reference exists
        if (Purchase::where('reference', $code)->orWhere('setbc_reference', $code)->exists()) {
            return $this->generateReference(); // Recursive call
        }

        return $code;
    }

    /**
     * Create sealed item for traceability
     *
     * @param User $user
     * @param string $code
     * @param PurchaseItem $purchaseItem
     * @return void
     */
    private function createSealedItem($user, $code, $purchaseItem)
    {
        try {
            $agribusinessId = $user->agribusiness_id ?? null;

            Sealed::firstOrCreate(['code' => $code], [
                'purchase_item_id' => $purchaseItem->id,
                'agribusiness_id' => $agribusinessId,
            ]);
        } catch (\Exception $e) {
            Log::warning("Failed to create sealed item", [
                'code' => $code,
                'purchase_item_id' => $purchaseItem->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Parse date string from multiple formats
     *
     * @param string $dateString
     * @return Carbon
     */
    private function parseDateString($dateString)
    {
        $formats = [
            'd/m/Y H:i:s',
            'd\/m\/Y H:i:s',
            'd-m-Y H:i:s',
            'Y-m-d H:i:s',
            'd/m/Y H:i',
            'd\/m\/Y H:i',
            'd-m-Y H:i',
            'Y-m-d H:i',
            'Ymd H:i:s',
            'Ymd H:i',
        ];

        foreach ($formats as $format) {
            try {
                return Carbon::createFromFormat($format, $dateString);
            } catch (\Exception $e) {
                continue;
            }
        }

        // Fallback to Carbon parse
        try {
            return Carbon::parse($dateString);
        } catch (\Exception $e) {
            Log::warning('Unable to parse date: ' . $dateString);
            return Carbon::now();
        }
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Boolean::make('Confirm Replay', 'confirm')
                ->help('For purchases with amount_push > 0: Creates purchase directly in database with failed payment. For amount_push = 0: Calls API. Deletes Redis duplicate prevention key.')
                ->default(false)
                ->required()
                ->rules('accepted'),

            Textarea::make('Notes', 'notes')
                ->help('Optional notes about why this activity is being replayed (will be included in paiement_failed reason)')
                ->nullable()
                ->rows(3)
        ];
    }
}
