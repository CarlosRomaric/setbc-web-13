<?php

namespace App\Observers;

use App\Models\PurchaseItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PurchaseItemObserver
{
    /**
     * Handle the PurchaseItem "created" event.
     *
     * @param  \App\Models\PurchaseItem  $purchaseItem
     * @return void
     */
    public function created(PurchaseItem $purchaseItem)
    {
        $this->scheduleParentPurchaseUpdate($purchaseItem);
    }

    /**
     * Handle the PurchaseItem "updated" event.
     *
     * @param  \App\Models\PurchaseItem  $purchaseItem
     * @return void
     */
    public function updated(PurchaseItem $purchaseItem)
    {
        // Only update if weight or code changed
        if ($purchaseItem->isDirty(['weight', 'code'])) {
            $this->scheduleParentPurchaseUpdate($purchaseItem);
        }
    }

    /**
     * Handle the PurchaseItem "deleted" event.
     *
     * @param  \App\Models\PurchaseItem  $purchaseItem
     * @return void
     */
    public function deleted(PurchaseItem $purchaseItem)
    {
        $this->scheduleParentPurchaseUpdate($purchaseItem);
    }

    /**
     * Handle the PurchaseItem "restored" event.
     *
     * @param  \App\Models\PurchaseItem  $purchaseItem
     * @return void
     */
    public function restored(PurchaseItem $purchaseItem)
    {
        $this->scheduleParentPurchaseUpdate($purchaseItem);
    }

    /**
     * Handle the PurchaseItem "force deleted" event.
     *
     * @param  \App\Models\PurchaseItem  $purchaseItem
     * @return void
     */
    public function forceDeleted(PurchaseItem $purchaseItem)
    {
        $this->scheduleParentPurchaseUpdate($purchaseItem);
    }

    /**
     * Schedule deferred update for parent purchase to batch multiple item changes
     */
    private function scheduleParentPurchaseUpdate(PurchaseItem $purchaseItem)
    {
        if ($purchaseItem->purchase_id) {
            static $scheduled = [];
            
            // Convert UUID to string for array key
            $purchaseIdString = (string) $purchaseItem->purchase_id;
            
            // Schedule update for this purchase if not already scheduled
            if (!isset($scheduled[$purchaseIdString])) {
                $scheduled[$purchaseIdString] = true;
                
                // Defer until end of current request/transaction
                register_shutdown_function(function() use ($purchaseItem) {
                    $this->updateParentPurchase($purchaseItem->purchase_id);
                });
            }
        }
    }

    /**
     * Update parent purchase hash and total_weight (optimized version)
     */
    private function updateParentPurchase($purchaseId)
    {
        try {
            // Use direct database queries for efficiency
            $purchase = \App\Models\Purchase::find($purchaseId);
            
            if ($purchase) {
                // Get purchase items count and total weight in one query
                $stats = DB::table('purchase_items')
                    ->where('purchase_id', $purchaseId)
                    ->selectRaw('COUNT(*) as count, SUM(weight) as total_weight')
                    ->first();
                
                if ($stats && $stats->count > 0) {
                    // Get purchase items for hash calculation
                    $items = DB::table('purchase_items')
                        ->where('purchase_id', $purchaseId)
                        ->select('code', 'weight')
                        ->get();
                    
                    // Generate hash
                    $hash = $this->generateCrc32Hash($purchase, $items);
                    
                    // Direct database update to avoid observer loops
                    DB::table('purchases')
                        ->where('id', $purchaseId)
                        ->update([
                            'hash' => $hash,
                            'total_weight' => $stats->total_weight,
                            'updated_at' => now()
                        ]);
                } else {
                    // No items - clear hash and weight
                    DB::table('purchases')
                        ->where('id', $purchaseId)
                        ->update([
                            'hash' => null,
                            'total_weight' => null,
                            'updated_at' => now()
                        ]);
                }
            }
        } catch (\Exception $e) {
            // Log error but don't break the application
            Log::error('Failed to update purchase hash/weight: ' . $e->getMessage());
        }
    }

    /**
     * Generate CRC32 hash based on purchase items codes and weights
     * Using the same logic as PreventSameRequestSync middleware
     */
    private function generateCrc32Hash($purchase, $items)
    {
        $weights = [];
        
        foreach ($items as $item) {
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
