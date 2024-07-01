<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;

class UpdateKYCStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kyc:update';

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

        $filePath = storage_path('t_customers.csv');
        if(file_exists($filePath))
        {
            $csvData = array_map('str_getcsv', file($filePath));
            $fail = 0;
            foreach($csvData as $key=>$row)
            {
                try {
                    $row = explode(';',$row[0]);
                    $phone = $row[1];
                    $phone = str_replace('+225','',$phone);
                    $farmer = Farmer::where('phone',$phone)->get()->first();
                    if(!is_null($farmer))
                    {
                        $farmer->kyc = 0;
                        $farmer->save();
                    }

                } catch (\Throwable $th) {
                    var_dump($row[0]);
                }

            }


        }
        return 0;

    }
}
