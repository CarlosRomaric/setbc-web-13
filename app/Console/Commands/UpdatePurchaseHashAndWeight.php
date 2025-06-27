<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Support\Facades\DB;

class UpdatePurchaseHashAndWeight extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:update-hash-weight {--batch=100 : Number of purchases to process per batch}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update hash and total_weight columns for purchases based on purchase items';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $batchSize = (int) $this->option('batch');
        
        $this->info('Starting to update purchase hash and total_weight columns...');
        
        $totalPurchases = Purchase::count();
        $this->info("Total purchases to process: {$totalPurchases}");
        
        $processed = 0;
        $bar = $this->output->createProgressBar($totalPurchases);
        $bar->start();
        
        Purchase::with('purchaseItems')->chunk($batchSize, function ($purchases) use (&$processed, $bar) {
            foreach ($purchases as $purchase) {
                $this->updatePurchaseHashAndWeight($purchase);
                $processed++;
                $bar->advance();
            }
        });
        
        $bar->finish();
        $this->newLine();
        $this->info("Successfully processed {$processed} purchases.");
        
        return 0;
    }

    /**
     * Update hash and total_weight for a single purchase
     */
    private function updatePurchaseHashAndWeight(Purchase $purchase)
    {
        // Calculate total weight
        $totalWeight = $purchase->purchaseItems->sum('weight');
        
        // Generate hash using the same logic as PreventSameRequestSync middleware
        $hash = $this->generateCrc32Hash($purchase);
        
        // Update the purchase
        $purchase->update([
            'hash' => $hash,
            'total_weight' => $totalWeight
        ]);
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
