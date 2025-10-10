<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Year;
use App\Models\MonitoringActivity;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ValidateAndFixPurchaseItems extends Action
{
    use InteractsWithQueue, Queueable;

    public $name = 'Validate & Fix Purchase Items';

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $results = [
            'validated' => 0,
            'fixed' => 0,
            'errors' => 0,
            'details' => []
        ];

        foreach ($models as $purchase) {
            try {
                $result = $this->validateAndFixPurchase($purchase);

                if ($result['status'] === 'valid') {
                    $results['validated']++;
                } elseif ($result['status'] === 'fixed') {
                    $results['fixed']++;
                }

                $results['details'][] = $result['message'];
            } catch (\Exception $e) {
                $results['errors']++;
                $results['details'][] = "Purchase #{$purchase->reference}: Error - {$e->getMessage()}";

                Log::error('ValidateAndFixPurchaseItems error', [
                    'purchase_id' => $purchase->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        $summary = "✓ Validated: {$results['validated']} | ✓ Fixed: {$results['fixed']} | ✗ Errors: {$results['errors']}";

        return Action::message($summary);
    }

    /**
     * Validate and fix a single purchase
     */
    private function validateAndFixPurchase($purchase)
    {
        Log::info('ValidateAndFixPurchaseItems - START', [
            'purchase_id' => $purchase->id,
            'reference' => $purchase->reference
        ]);

        // Get request data from Redis
        $redisKey = 'achats:' . $purchase->id;
        $requestData = Redis::get($redisKey);

        if (!$requestData) {
            Log::warning('ValidateAndFixPurchaseItems - No Redis data, checking monitoring activity', [
                'purchase_id' => $purchase->id,
                'redis_key' => $redisKey,
                'reference_synchro' => $purchase->reference_synchro
            ]);

            // Try to get data from monitoring activity
            $monitoringActivity = $purchase->findMonitoringActivity();

            if (!$monitoringActivity || !$monitoringActivity->activity_input) {
                Log::error('ValidateAndFixPurchaseItems - No data source available', [
                    'purchase_id' => $purchase->id,
                    'has_monitoring_activity' => !is_null($monitoringActivity),
                    'has_activity_input' => $monitoringActivity ? !is_null($monitoringActivity->activity_input) : false
                ]);
                return [
                    'status' => 'error',
                    'message' => "Purchase #{$purchase->reference}: No request data found in Redis or Monitoring Activity"
                ];
            }

            // Use activity_input from monitoring activity
            $data = is_string($monitoringActivity->activity_input)
                ? json_decode($monitoringActivity->activity_input, true)
                : $monitoringActivity->activity_input;

            Log::info('ValidateAndFixPurchaseItems - Monitoring activity data retrieved', [
                'purchase_id' => $purchase->id,
                'monitoring_activity_id' => $monitoringActivity->id,
                'has_parameters' => isset($data['parameters']),
                'has_id' => isset($data['id']),
                'data_keys' => array_keys($data)
            ]);
        } else {
            $data = json_decode($requestData, true);

            Log::info('ValidateAndFixPurchaseItems - Redis data retrieved', [
                'purchase_id' => $purchase->id,
                'has_parameters' => isset($data['parameters']),
                'has_id' => isset($data['id']),
                'data_keys' => array_keys($data)
            ]);
        }

        // Handle nested structure - data might be at root or in 'parameters' key
        // Check multiple possible locations for the data
        if (isset($data['parameters'])) {
            // Data is nested in parameters
            $params = $data['parameters'];
        } elseif (isset($data['id'])) {
            // Data is at root level
            $params = $data;
        } else {
            // Fallback to data itself
            $params = $data;
        }

        // Extract weights from request data
        $weightsJson = $params['weights'] ?? null;

        if (!$weightsJson) {
            return [
                'status' => 'error',
                'message' => "Purchase #{$purchase->reference}: No weights data found in request data"
            ];
        }

        // Parse weights - handle both JSON string and array
        if (is_string($weightsJson)) {
            $expectedWeights = json_decode($weightsJson, true);
        } elseif (is_array($weightsJson)) {
            $expectedWeights = $weightsJson;
        } else {
            $expectedWeights = null;
        }

        if (!is_array($expectedWeights) || empty($expectedWeights)) {
            return [
                'status' => 'error',
                'message' => "Purchase #{$purchase->reference}: Invalid or empty weights format"
            ];
        }

        // Get expected cash amount
        $expectedCashAmount = floatval($params['amount_cash'] ?? 0);

        Log::info('ValidateAndFixPurchaseItems - Parsed weights', [
            'purchase_id' => $purchase->id,
            'expected_weights_count' => count($expectedWeights),
            'expected_cash_amount' => $expectedCashAmount,
            'weights' => $expectedWeights
        ]);

        // Get actual purchase items
        $actualItems = $purchase->purchaseItems;

        // Get year price
        $year = $purchase->year;
        if (!$year) {
            return [
                'status' => 'error',
                'message' => "Purchase #{$purchase->reference}: Year not found"
            ];
        }

        // Validate: Check if items match
        $actualCodes = $actualItems->pluck('code')->toArray();
        $expectedCodes = array_column($expectedWeights, 'code');

        $missingCodes = array_diff($expectedCodes, $actualCodes);
        $actualItemsTotal = $actualItems->sum('amount');
        $actualCashAmount = $purchase->cash_amount; // The value stored in DB
        $expectedCalculatedCashAmount = $actualItemsTotal - $purchase->amount_push;

        // Check if valid: items exist AND cash_amount is correct
        $itemsValid = empty($missingCodes);
        $cashAmountValid = abs($actualCashAmount - $expectedCalculatedCashAmount) < 0.01;

        if ($itemsValid && $cashAmountValid) {
            Log::info('ValidateAndFixPurchaseItems - Already valid', [
                'purchase_id' => $purchase->id,
                'reference' => $purchase->reference,
                'items_total' => $actualItemsTotal,
                'cash_amount_db' => $actualCashAmount,
                'calculated_cash' => $expectedCalculatedCashAmount
            ]);
            return [
                'status' => 'valid',
                'message' => "Purchase #{$purchase->reference}: Already valid ✓"
            ];
        }

        Log::info('ValidateAndFixPurchaseItems - Needs fixing', [
            'purchase_id' => $purchase->id,
            'items_valid' => $itemsValid,
            'cash_amount_valid' => $cashAmountValid,
            'missing_codes_count' => count($missingCodes),
            'missing_codes' => $missingCodes,
            'items_total' => $actualItemsTotal,
            'cash_amount_db' => $actualCashAmount,
            'calculated_cash' => $expectedCalculatedCashAmount,
            'amount_push' => $purchase->amount_push
        ]);

        // Fix: Create missing items
        $itemsCreated = 0;
        $itemsSkipped = 0;

        foreach ($expectedWeights as $weightData) {
            $code = $weightData['code'] ?? $weightData['qr_code'] ?? '';
            $weight = floatval($weightData['weight'] ?? 0);

            // Skip if code is empty
            if (empty($code)) {
                Log::warning('ValidateAndFixPurchaseItems - Empty code in weight data', [
                    'purchase_id' => $purchase->id,
                    'weight_data' => $weightData
                ]);
                $itemsSkipped++;
                continue;
            }

            // Skip if already exists in memory
            if (in_array($code, $actualCodes)) {
                Log::debug('ValidateAndFixPurchaseItems - Code already exists in memory', [
                    'purchase_id' => $purchase->id,
                    'code' => $code
                ]);
                $itemsSkipped++;
                continue;
            }

            // Double-check: verify code doesn't exist in database for ANY purchase
            // (sealed codes are unique across all purchases)
            $existingItem = PurchaseItem::where('code', $code)->first();

            if ($existingItem) {
                Log::warning('ValidateAndFixPurchaseItems - Code already exists in database', [
                    'purchase_id' => $purchase->id,
                    'code' => $code,
                    'existing_item_id' => $existingItem->id,
                    'existing_purchase_id' => $existingItem->purchase_id,
                    'same_purchase' => $existingItem->purchase_id === $purchase->id
                ]);
                $itemsSkipped++;
                continue;
            }

            // Create missing purchase item
            $amount = $weight * $year->price;

            PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'code' => $code,
                'weight' => number_format($weight, 2, '.', ''),
                'amount' => $amount,
            ]);

            Log::info('ValidateAndFixPurchaseItems - Created purchase item', [
                'purchase_id' => $purchase->id,
                'code' => $code,
                'weight' => $weight,
                'amount' => $amount
            ]);

            $itemsCreated++;
        }

        // Recalculate and update cash_amount
        // Force refresh purchase items from database to include newly created items
        $purchase->load('purchaseItems');
        $newTotalAmount = $purchase->purchaseItems->sum('amount');
        $newCashAmount = $newTotalAmount - $purchase->amount_push;

        // Update cash_amount in database
        $oldCashAmount = $purchase->cash_amount;

        // Use raw DB update to ensure it bypasses any issues
        $updated = DB::table('purchases')
            ->where('id', $purchase->id)
            ->update([
                'cash_amount' => $newCashAmount,
                'updated_at' => now()
            ]);

        // Verify the update worked by reading it back
        $verifyPurchase = DB::table('purchases')
            ->where('id', $purchase->id)
            ->select('cash_amount')
            ->first();

        Log::info('ValidateAndFixPurchaseItems - Updated cash_amount', [
            'purchase_id' => $purchase->id,
            'reference' => $purchase->reference,
            'old_cash_amount' => $oldCashAmount,
            'new_cash_amount' => $newCashAmount,
            'verified_cash_amount' => $verifyPurchase->cash_amount ?? 'NULL',
            'total_items_amount' => $newTotalAmount,
            'amount_push' => $purchase->amount_push,
            'items_created' => $itemsCreated,
            'items_skipped' => $itemsSkipped,
            'updated_rows' => $updated
        ]);

        $message = "Purchase #{$purchase->reference}: Created {$itemsCreated} missing items";
        if ($itemsSkipped > 0) {
            $message .= " (skipped {$itemsSkipped} existing)";
        }
        $message .= ", updated cash_amount from " .
                    number_format($oldCashAmount, 2) . " to " . number_format($newCashAmount, 2) .
                    " (verified: " . number_format($verifyPurchase->cash_amount ?? 0, 2) . ")";

        return [
            'status' => 'fixed',
            'message' => $message
        ];
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [];
    }
}
