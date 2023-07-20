<?php


namespace App\Jobs;


use App\Models\Sealed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Log;

class StoreSealedHashInRedisJob implements ShouldQueue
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
        Log::info("zip command is initiated");
        Artisan::call("zip:sealed", [
            '--departement' => $this->department
        ]);
        // $hashValue = "";
        // Sealed::query()
        //     ->whereHas('lot.departement', fn ($query) => $query->where('name', '=', $this->department))
        //     ->chunk(5000, function ($records) use (&$hashValue) {
        //         $tempHashValue = hash('sha256', $records);
        //         $hashValue = hash('sha256', $hashValue.$tempHashValue);
        //         return $hashValue;
        //     });

        // $redis = Redis::connection();
        // $redis->set("SEALED_HASH_$this->department", $hashValue);
    }

}
