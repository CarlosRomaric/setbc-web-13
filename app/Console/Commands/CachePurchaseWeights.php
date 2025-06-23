<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use App\Models\Purchase;

class CachePurchaseWeights extends Command
{
    protected $signature = 'cache:purchase-weights';
    protected $description = 'Cache total weights of purchases and group keys into Redis';

    public function handle()
    {
        $this->info('Caching purchase weights and grouping keys...');

        // Chunking for performance
        Purchase::with(['purchaseItems', 'user.agribusiness.delegation', 'year'])
            ->chunk(500, function ($purchases) {
                foreach ($purchases as $purchase) {


                    $totalWeight = $purchase->purchaseItems->sum('weight');

                    // 1. Store total weight per purchase
                    Redis::hset('purchase:weight', $purchase->id, $totalWeight);

                    // 2. Build grouping keys
                    $user = $purchase->user;
                    if (!$user || !$user->agribusiness || !$user->agribusiness->delegation) {
                        continue; // Skip if hierarchy is broken
                    }

                    $coopId = $user->agribusiness->id;
                    $delegationId = $user->agribusiness->delegation->id;
                    $yearId = $purchase->year->id;

                    Redis::sadd("purchases:agribusiness:$coopId", $purchase->id);
                    Redis::sadd("purchases:delegation:$delegationId", $purchase->id);
                    Redis::sadd("purchases:year:$yearId", $purchase->id);
                    Redis::sadd("purchases:delegation:$delegationId:year:$yearId", $purchase->id);
                }
            });

        $this->info('Redis cache updated with purchase weights and groupings.');
    }
}