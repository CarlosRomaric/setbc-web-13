<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;

class updateFarmers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmers:update';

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
        $filePath = storage_path('farmers.csv');
        if(file_exists($filePath))
        {
            $csvData = array_map('str_getcsv', file($filePath));
            foreach($csvData as $key=>$row)
            {
                try {
                    $row = explode(';',$row[0]);
                    $matricule = $row[0];
                    $phone = $row[5];
                    $phone = str_replace('+225','',$phone);
                    $farmer = Farmer::where('identifier',$matricule)->get()->first();
                    $farmer->phone = $phone;
                    $farmer->save();
                } catch (\Throwable $th) {
                    var_dump($row[0]);
                }

            }


        }
        
        return 0;
    }
}
