<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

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
        $push_cooperative = file_get_contents(storage_path('push_cooperatives.csv'));
        $push_data = [];
        $setbc_cooperative = file_get_contents(storage_path('setbc_cooperatives.csv'));
        $setbc_data = [];
        $push_cooperative = explode("\n",$push_cooperative);
        $setbc_cooperative = explode("\n",$setbc_cooperative);

        foreach($push_cooperative as $push)
        {
            $data = explode(",",$push);
            $obj = [
                "id"=>$data[0],
                "name"=>$data[1],
            ];
            array_push($push_data,$obj);
        }

        foreach($setbc_cooperative as $setbc)
        {
            $data = explode(",",$setbc);
            $obj = [
                "id"=>$data[4],
                "name"=>$data[1],
            ];
            array_push($setbc_data,$obj);
        }

        $push_data = collect($push_data);
        $setbc_data = collect($setbc_data);


        $elementsInAOnly = $push_data->diffUsing($setbc_data, function ($itemA, $itemB) {
            // Compare based on a specific attribute/key
            return $itemA['id'] === $itemB['id'];
        });

        dd($elementsInAOnly);



        return 0;
    }
}
