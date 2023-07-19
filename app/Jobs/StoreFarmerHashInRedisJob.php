<?php


namespace App\Jobs;


use App\Models\Farmer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class StoreFarmerHashInRedisJob implements ShouldQueue
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $department;

    /**
     * StoreFarmerHashInRedisJob constructor.
     * @param $department
     */
    public function __construct($department)
    {
        $this->department = $department;
    }

    public function handle()
    {
        Artisan::call("zip:farmer", [
            '--departement' => $this->department
        ]);

        // $hashValue = "";
        // Farmer::query()
        //     ->where('departement', '=', $this->department)
        //     ->chunk(5000, function ($records) use (&$hashValue) {
        //         $tempHashValue = hash('sha256', $records);
        //         $hashValue = hash('sha256', $hashValue.$tempHashValue);
        //         return $hashValue;
        //     });

        // $redis = Redis::connection();
        // $redis->set(Str::upper("FARMER_HASH_$this->department"), $hashValue);
    }

}
