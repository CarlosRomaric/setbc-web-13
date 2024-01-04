<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PurchaseItem;

class FixChargement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:fix';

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
        $sealeds = [];
        
        $jobs = file_get_contents(storage_path('debugjobs.json'));
        $jobs = json_decode($jobs);

        foreach($jobs as $job)
        {
            $items = $job->request->items;
            foreach($items as $item)
            {
               $sealeds[$item->code]=$item->weight;
            }
        }

        $weight = 0.0;
        foreach($sealeds as $key=>$value)
        {
            $val = (double)$value;
            $weight = $weight + $val;
        }

        dd($weight);

        return 0;
    }
}
