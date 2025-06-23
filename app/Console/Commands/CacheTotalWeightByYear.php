<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use App\Models\Year;

class CacheTotalWeightByYear extends Command
{
    protected $signature = 'cache:total-weight:by-year';
    protected $description = 'Aggregate total purchase weight per year using Redis and store in a new Redis key';

    public function handle()
    {
        $this->info('Calculating total weight per year from Redis...');

        // Get all year keys (optional: you could also fetch year IDs from DB)
        $keys = Year::all();

        foreach ($keys as $key) {
            // Extract year ID from key, e.g., "purchases:year:2025"
            $yearId = $key->id;

            // Step 1: Get all purchase IDs for this year
            $purchaseIds = Redis::smembers("purchases:year:$yearId");

            if (empty($purchaseIds))
                continue;

            // Step 2: Get weights from purchase:weight hash
            $weights = Redis::hmget('purchase:weight', $purchaseIds);

            // Step 3: Calculate total
            $totalWeight = array_sum(array_map('floatval', $weights));

            // Step 4: Store in total:weight:year:{year_id}
            Redis::set("total:weight:year:$yearId", $totalWeight);

            $this->line("Year $yearId: $totalWeight");
        }

        $this->info('All total weights by year cached.');
    }
}