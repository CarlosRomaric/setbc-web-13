<?php

namespace App\Observers;

use App\Jobs\StoreSealedHashInRedisJob;
use App\Models\Purchase;
use Illuminate\Support\Facades\DB;

class PurchaseObserver
{
    /**
     * Handle the Purchase "created" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function created(Purchase $purchase)
    {
        // StoreSealedHashInRedisJob::dispatch($purchase->farmer->departement);
        
        // Don't calculate hash/weight on creation - wait for purchase items to be added
    }

    /**
     * Handle the Purchase "updated" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function updated(Purchase $purchase)
    {
        // StoreSealedHashInRedisJob::dispatch($purchase->farmer->departement);
        
        // Only update hash/weight if the update isn't from our own observer
        if (!$this->isUpdatingHashAndWeight($purchase)) {
            $this->updateHashAndTotalWeight($purchase);
        }
    }

    /**
     * Handle the Purchase "saved" event (after all related data is saved).
     *
     * @param Purchase $purchase
     * @return void
     */
    public function saved(Purchase $purchase)
    {
        // Only calculate if we have purchase items and we're not in a hash/weight update
        if (!$this->isUpdatingHashAndWeight($purchase) && $purchase->purchaseItems()->count() > 0) {
            $this->scheduleHashAndWeightUpdate($purchase);
        }
    }

    /**
     * Handle the Purchase "deleted" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function deleted(Purchase $purchase)
    {
        // StoreSealedHashInRedisJob::dispatch($purchase->farmer->departement);
    }

    /**
     * Handle the Purchase "restored" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function restored(Purchase $purchase)
    {
        // Update hash and total_weight when purchase is restored
        $this->updateHashAndTotalWeight($purchase);
    }

    /**
     * Handle the Purchase "force deleted" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function forceDeleted(Purchase $purchase)
    {
        //
    }

    /**
     * Static flag to prevent infinite loops when updating hash/weight
     */
    private static $updatingHashAndWeight = [];

    /**
     * Check if we're currently updating hash and weight for this purchase
     */
    private function isUpdatingHashAndWeight(Purchase $purchase)
    {
        $purchaseId = (string) $purchase->id;
        return isset(self::$updatingHashAndWeight[$purchaseId]);
    }

    /**
     * Schedule a deferred hash and weight update to avoid multiple calculations
     */
    private function scheduleHashAndWeightUpdate(Purchase $purchase)
    {
        // Use PHP's register_shutdown_function to defer until end of request
        static $scheduled = [];
        
        $purchaseId = (string) $purchase->id;
        if (!isset($scheduled[$purchaseId])) {
            $scheduled[$purchaseId] = true;
            
            register_shutdown_function(function() use ($purchase) {
                $this->updateHashAndTotalWeight($purchase);
            });
        }
    }

    /**
     * Update hash and total_weight for a purchase (optimized version)
     */
    private function updateHashAndTotalWeight(Purchase $purchase)
    {
        // Set flag to prevent infinite loops
        $purchaseId = (string) $purchase->id;
        self::$updatingHashAndWeight[$purchaseId] = true;
        
        try {
            // Reload purchase items to ensure we have latest data
            $purchase->load('purchaseItems');
            
            // Only update if purchase has items
            if ($purchase->purchaseItems->count() > 0) {
                // Calculate total weight
                $totalWeight = $purchase->purchaseItems->sum('weight');
                
                // Generate hash using the same logic as PreventSameRequestSync middleware
                $hash = $this->generateCrc32Hash($purchase);
                
                // Use direct DB update to avoid triggering model events
                DB::table('purchases')
                    ->where('id', $purchase->id)
                    ->update([
                        'hash' => $hash,
                        'total_weight' => $totalWeight,
                        'updated_at' => now()
                    ]);
                
                // Update the model instance in memory
                $purchase->hash = $hash;
                $purchase->total_weight = $totalWeight;
            } else {
                // Clear hash and weight if no items
                DB::table('purchases')
                    ->where('id', $purchase->id)
                    ->update([
                        'hash' => null,
                        'total_weight' => null,
                        'updated_at' => now()
                    ]);
                
                $purchase->hash = null;
                $purchase->total_weight = null;
            }
        } finally {
            // Always clear the flag
            unset(self::$updatingHashAndWeight[$purchaseId]);
        }
    }

    /**
     * Generate CRC32 hash based on purchase items codes and weights
     * Using the same logic as PreventSameRequestSync middleware
     */
    private function generateCrc32Hash(Purchase $purchase)
    {
        $weights = [];
        
        foreach ($purchase->purchaseItems as $item) {
            $weights[] = [
                'c' => $item->code,
                'w' => (int) $item->weight
            ];
        }
        
        $obj = [
            'w' => $weights,
            'farmer_id' => $purchase->farmer_id,
            'user_id' => $purchase->user_id,
        ];
        
        $jsonString = json_encode($obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        
        $crc = $this->crc32($jsonString);
        
        return sprintf('%08x', $crc & 0xFFFFFFFF);
    }

    /**
     * CRC32 calculation - same as PreventSameRequestSync middleware
     */
    private function crc32($input)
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
     * Generate CRC table - same as PreventSameRequestSync middleware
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
}
