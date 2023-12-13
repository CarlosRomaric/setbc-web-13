<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PurchaseItem;
use App\Models\Sealed;

class VerifyDuplicateSealedinChargement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed:duplicate';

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
        $data = file_get_contents(storage_path('duplicate_sealed_chargement.json'));
        $data = json_decode($data);
        $result = [];
        $duplicates = [];
        $total_weight = 0;

        foreach($data as $sealed)
        {
            try {
                if(!in_array($sealed->sealed_id,$result))
                {
                    array_push($result,$sealed->sealed_id);
                    $sealed_code = Sealed::find($sealed->sealed_id)->code;
                    $weight = PurchaseItem::where('code',$sealed_code)->get()->first()->weight;
                    $total_weight = $total_weight + $weight;
    
                }else{
                    array_push($duplicates,$sealed->sealed_id);
                }
            } catch (\Throwable $th) {
                //throw $th;
                var_dump($sealed->sealed_id);
            }

        
        }

        dd($total_weight);


        return 0;
    }
}

