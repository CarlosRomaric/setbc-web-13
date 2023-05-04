<?php


namespace App\Jobs;


use App\Models\Sealed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class StoreSealedHashInRedisJob implements ShouldQueue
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
        Sealed::chunk(5000, function ($records) use (&$hashValue) {
            $tempHashValue = hash('sha256', $records);
            $hashValue = hash('sha256', $hashValue.$tempHashValue);
            return $hashValue;
        });

        $redis = Redis::connection();
        $redis->set('SEALED_HASH', $hashValue);
    }

}
