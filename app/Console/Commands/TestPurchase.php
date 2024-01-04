<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class TestPurchase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchase:test';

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




        $sealeds = file_get_contents(storage_path('purchase.json'));
        $sealeds = json_decode($sealeds);
        $sealeds = array_slice($sealeds,0,500);
        $output = [];
        $weights = [];

        foreach($sealeds as $item)
        {
            $obj = [
                'weight'=>'60',
                'code'=>$item->code
            ];

            array_push($weights,$obj);
        }

        $weights = json_encode($weights);

        $obj = [
            "id"=> "635124ea-0225-4da2-a064-c563d4aa32b3",
            "farmer_id"=> "d7464a95-dfd9-42b1-806e-1ca7b1612d75",
            "amount_push"=> 5500,
            "latitude"=> 5.3261681,
            "longitude"=> -4.0213494,
            "origin"=> "ONLINE",
            "type"=> "GROUPEE",
            "year_id"=> "c775277b-9f41-4339-a6ff-c8475ab5e4dd",
            "speculation_id"=> "003d4339-ef3d-42e3-987c-d3f17ef557ba",
            "speculation_name"=> "Cacao",
            "weights"=> $weights,
            "certifications"=> "BOB"
        ];
        
        file_put_contents(storage_path('puchasedto.json'),json_encode($obj));
        return 0;



        return 0;
    }
}
