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
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $successCount = 0;
        $failCount = 0;
        $errors = [];

        foreach ($models as $activity) {
            // 1. Validate activity is replayable
            if ($activity->status !== 'failed') {
                $errors[] = "Activity #{$activity->id}: Only failed activities can be replayed";
                $failCount++;
                continue;
            }

            $path = $activity->activity_input['path'] ?? '';
            if (!str_contains($path, 'purchase/sms/store') && !str_contains($path, 'purchase/store')) {
                $errors[] = "Activity #{$activity->id}: This activity type is not supported for replay";
                $failCount++;
                continue;
            }

            // 2. Extract request parameters
            $params = $activity->activity_input['parameters'] ?? [];

            if (empty($params)) {
                $errors[] = "Activity #{$activity->id}: No parameters found in activity input";
                $failCount++;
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

            // 7. Create personal access token for API call
            try {
                $token = $user->createToken('replay-action-' . time())->accessToken;
            } catch (\Exception $e) {
                $errors[] = "Activity #{$activity->id}: Failed to create auth token: " . $e->getMessage();
                $failCount++;
                continue;
            }

            // 8. Make internal API call
            try {
                // Use HTTP to prodccc.setbc.ci (Apache will handle it on port 80)
                // This avoids all SSL certificate issues
                // Ensure path has no leading slash and build full URL
                $cleanPath = ltrim($path, '/');

                // Make sure we're using the public folder path since Apache DocumentRoot is public_html/public
                $fullUrl = 'http://prodccc.setbc.ci/' . $cleanPath;

                Log::info("Replay action - URL construction", [
                    'original_path' => $path,
                    'cleaned_path' => $cleanPath,
                    'full_url' => $fullUrl,
                    'note' => 'If 404, check if path needs /api prefix or DocumentRoot'
                ]);

                // Log detailed request information
                Log::info("Replay action - Request details", [
                    'activity_id' => $activity->id,
                    'url' => $fullUrl,
                    'method' => 'POST',
                    'user_id' => $userId,
                    'farmer_id' => $params['farmer_id'] ?? null,
                    'amount_push' => $params['amount_push'] ?? null,
                    'weights_count' => count($params['weights'] ?? []),
                    'request_payload' => $params,
                    'headers' => [
                        'X-Replay-Action' => 'true',
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                        'Authorization' => 'Bearer [HIDDEN]'
                    ],
                    'replayed_by' => auth()->user()->id,
                    'replayed_by_name' => auth()->user()->firstname . ' ' . auth()->user()->lastname,
                    'replay_notes' => $fields->get('notes'),
                    'timestamp' => now()->toDateTimeString()
                ]);

                $response = Http::withToken($token)
                    ->withHeaders([
                        'X-Replay-Action' => 'true', // Skip monitoring middleware
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ])
                    ->withOptions([
                        'verify' => false, // Disable SSL verification for internal calls
                        'allow_redirects' => false, // Don't follow redirects to avoid http->https conversion
                    ])
                    ->timeout(60)
                    ->post($fullUrl, $params);

                // Log detailed response information
                Log::info("Replay action - Response details", [
                    'activity_id' => $activity->id,
                    'status_code' => $response->status(),
                    'success' => $response->successful(),
                    'response_body' => $response->json(),
                    'response_headers' => $response->headers(),
                    'response_time_ms' => $response->handlerStats()['total_time'] ?? null,
                    'timestamp' => now()->toDateTimeString()
                ]);

                // 9. Log replay result
                if ($response->successful()) {
                    // Update original activity status to success
                    $activity->update([
                        'status' => 'success',
                        'activity_output' => array_merge(
                            $activity->activity_output ?? [],
                            [
                                'replayed_at' => now()->toDateTimeString(),
                                'replayed_by' => auth()->user()->id,
                                'replay_response' => $response->json()
                            ]
                        )
                    ]);

                    // Create new monitoring activity for the replay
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
                        'activity_output' => $response->json(),
                        'status' => 'success',
                        'departement' => $activity->departement,
                        'agribusiness_id' => $activity->agribusiness_id,
                    ]);

                    $successCount++;

                    Log::info("Replay action - SUCCESS", [
                        'activity_id' => $activity->id,
                        'original_status' => 'failed',
                        'new_status' => 'success',
                        'response_status' => $response->status(),
                        'response_message' => $response->json()['message'] ?? null,
                        'response_data' => $response->json()['data'] ?? null,
                        'timestamp' => now()->toDateTimeString()
                    ]);
                } else {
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
                            'status_code' => $response->status(),
                            'body' => $response->body()
                        ],
                        'status' => 'failed',
                        'departement' => $activity->departement,
                        'agribusiness_id' => $activity->agribusiness_id,
                    ]);

                    $errors[] = "Activity #{$activity->id}: API call failed - " . $response->body();
                    $failCount++;

                    Log::error("Replay action - FAILED", [
                        'activity_id' => $activity->id,
                        'status_code' => $response->status(),
                        'error_body' => $response->body(),
                        'error_json' => $response->json(),
                        'response_headers' => $response->headers(),
                        'original_request' => [
                            'url' => $fullUrl,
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
                        'url' => $fullUrl ?? null,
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

        // Return appropriate message
        if ($successCount > 0 && $failCount === 0) {
            return Action::message("{$successCount} purchase(s) replayed successfully!");
        } elseif ($successCount > 0 && $failCount > 0) {
            return Action::danger("{$successCount} succeeded, {$failCount} failed. Errors: " . implode('; ', $errors));
        } else {
            return Action::danger("All replays failed. Errors: " . implode('; ', $errors));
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
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Boolean::make('Confirm Replay', 'confirm')
                ->help('This will delete the Redis duplicate prevention key and retry the purchase API call')
                ->default(false)
                ->required()
                ->rules('accepted'),

            Textarea::make('Notes', 'notes')
                ->help('Optional notes about why this activity is being replayed')
                ->nullable()
                ->rows(3)
        ];
    }
}
