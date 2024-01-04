<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Sealed;
use App\Models\VerifiedPurchase;
use Illuminate\Database\Eloquent\Builder;
use Log;

class TestVerifiedPurchase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'verify:test';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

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


        $code = '31112300478524';
        Log::info("code: ".$code);
        $sealed = Sealed::query()
                    ->where('code', '=', $code)
                    ->first();
    
        $verifiedPurchase = VerifiedPurchase::with('items')
            ->whereHas('items', function (Builder $builder) use ($code) {
                $builder->where('code', '=', $code);
            })
            ->first();
            Log::info('VerifiedPurchase: '.json_encode($verifiedPurchase));

        return 0;
    }
}
