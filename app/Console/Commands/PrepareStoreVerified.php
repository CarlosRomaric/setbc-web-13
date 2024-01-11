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
    protected $signature = 'store:verified {--user_id= : The user ID} {--storage_id= : The storage ID}';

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
        $sealeds = file_get_contents(storage_path('raw_sql_logs.json'));
        $sealeds = json_decode($sealeds);
        $result = [];
        $user_id = $this->option('user_id');
        $storage_id = $this->option('storage_id');
        if(!is_null($sealeds))
        {
            foreach($sealeds as $seald)
            {
                // $seald = json_decode($seald->content);
                $seald = $seald->content->uri;
                $seald = str_replace("/api/v1/purchase/","",$seald);
                $seald = explode("?",$seald);
                $seald = $seald[0];
                if(!in_array($seald,$result) && $seald!="store-verified")
                {
                    $obj = $this->prepareObject($seald,$user_id,$storage_id);
                    array_push($result,$obj);
                }
    
            }
            file_put_contents(storage_path('store_verified_body.json'),json_encode($result));
            return 0;
        }else{
            $this->error("No Logs found!");
        }

    }


    public function prepareObject($code,$user_id,$storage_id)
    {
        $obj = [
                'storage_id'=>$storage_id,
                'purchase_id'=>null,
                'user_id'=>$user_id,
                'status'=>'CORRECT',
                'code'=>$code,
                'latitude'=>0,
                'longitude'=>0
        ];

        return $obj;

    }
}
