<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Sealed;
use Log;
class validateSealedSequence extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed:sequence';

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
        $lot_ids = [
            'e7bfd3ef-1a49-4f5d-93a5-a09460e99a4e',
            'f0dbb9dc-e9bf-41ad-8926-6a45829f69e0'
        ];
        $count = 0;
        $sealeds = Sealed::whereIn("lot_id",$lot_ids)->where("statut","USED")->orderBy('code','asc')->get();
        // foreach($sealeds as $sealed)
        // {
        //     $code = $sealed->code;
        //     $code = (int)str_replace("02232400","",$code);
        //     if($count+1 == $code)
        //     {
        //         $count = $count+1;
        //     }else{
        //         dd($sealed->code);
        //     }
        // }


        foreach($sealeds as $sealed)
        {
            var_dump($sealed->code);
        }


        dd("done");
        return 0;
    }
}
