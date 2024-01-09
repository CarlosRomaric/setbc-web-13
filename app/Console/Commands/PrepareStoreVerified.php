<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PrepareStoreVerified extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'store:verified';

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
        $unique = [];
        $sealeds = file_get_contents(storage_path('sealed_november.json'));
        $sealeds = json_decode($sealeds);
        $result = [];
        foreach($sealeds as $seald)
        {
            if(!in_array($seald,$unique))
            {
                $obj = $this->prepareObject($seald);
                array_push($result,$obj);
            }
        }

        file_put_contents(storage_path('sealed_november_output.json'),json_encode($result));
        return 0;
    }


    public function prepareObject($code)
    {
        $obj = [
                'storage_id'=>'bf0fc3ba-fc9a-4155-ad88-f4cf1068246c',
                'purchase_id'=>null,
                'user_id'=>'f0ce14ef-4f44-48cd-8314-45bd5e0d0497',
                'status'=>'CORRECT',
                'code'=>$code->code,
                'latitude'=>0,
                'longitude'=>0
        ];

        return $obj;

    }
}
