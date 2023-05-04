<?php


namespace App\Jobs;


use App\Models\Farmer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class StoreFarmerHashInRedisJob implements ShouldQueue
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * StoreFarmerHashInRedisJob constructor.
     */
    public function __construct()
    {

    }

    public function handle()
    {
        $hashValue = "";
        Farmer::chunk(5000, function ($records) use (&$hashValue) {
            $tempHashValue = hash('sha256', $records);
            $hashValue = hash('sha256', $hashValue.$tempHashValue);
            return $hashValue;
        });

        $redis = Redis::connection();
        $redis->set('FARMER_HASH', $hashValue);
    }

}
