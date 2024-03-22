<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;

class CompareCooperatives extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'coop:compare';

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
        $push_cooperative = file_get_contents(storage_path('push_csv.csv'));
        $push_data = [];
        $setbc_cooperative = file_get_contents(storage_path('setbc_csv.csv'));
        $setbc_data = [];
        $push_cooperative = explode("\n", $push_cooperative);
        $setbc_cooperative = explode("\n", $setbc_cooperative);
        foreach ($push_cooperative as $push) {
            $data = explode(";", $push);
            if(count($data)>1)
            {
                $obj = [
                    "id" => $data[0],
                    "name" => $data[1],
                    "phone" => $data[2],
                    "created_at" => $data[3]
                ];
                array_push($push_data, $obj);
            }

        }

        foreach ($setbc_cooperative as $setbc) {
            $data = explode(";", $setbc);
            if(count($data)>1)
            {
                $obj = [
                    "id" => $data[2],
                    "name" => $data[0],
                    "phone" => $data[1],
                    "created_at"=>$data[3]
                ];
                array_push($setbc_data, $obj);
            }

        }

        $push_data = collect($push_data);
        $setbc_data = collect($setbc_data);
        $result = [];
        $coop_not_found = [];
        $count = 0;
        $found = false;

        foreach ($push_data as $push) {
            $push_id = $push['id'];
            $setbc_result = null;
            foreach ($setbc_data as $setbc) {
                if (trim($setbc['id']) == trim($push['id'])) {
                    $found = true;
                    if ($setbc['phone'] != $push['phone']) {
                        $obj = [
                            'code' => "Invalid Phone Number",
                            "PushID"=>$push['id'],
                            "SETBCID"=>$setbc['id'],
                            'PushName' => $push['name'],
                            'SetbcName' => $setbc['name'],
                            'push' => $push['phone'],
                            'setbc' => $setbc['phone'],
                            "pushDate" => $push['created_at']
                        ];

                        array_push($result, $obj);
                    }
                }
            }
        }
        if (!$found) {
            $name = $push['name'];
            $this->info("$name was not found: $push_id");
            $count++;
        }
dd($result);

        foreach($result as $cooperative)
        {
            $agribusiness = Agribusiness::where('pos_id',$cooperative['SETBCID'])->get()->first();
            if(!is_null($agribusiness))
            {
                $agribusiness->phone=$cooperative['push'];
                $agribusiness->save();
            }else{
                $this->info($cooperative['SetbcName'] . " was not found");
            }

        }

        return 0;
    }
}

