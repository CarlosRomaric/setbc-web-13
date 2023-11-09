<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;

class FarmersValidate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmers:check';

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
        $csvFilePath = storage_path('kycpiece.csv'); // Adjust the file path as needed
        $file = fopen($csvFilePath, 'r');
        if (!$file) {
            die("Failed to open the CSV file.");
        }


            while (($data = fgetcsv($file)) !== false) {
                
                try {
                    //code...
                    $data = $data[0];
                    $data = explode(';',$data);
                    $matricule = str_replace('"','',$data[8]);
                    $phone = $data[4];
                    $phone = str_replace('"','',$phone);
                    $phone = str_replace('+225','',$phone);
                    $phone = "99".$phone;
                    $farmer = Farmer::where('identifier',$matricule)->get()->first();
                    if(!is_null($farmer))
                    {
                        $farmer->phone = $phone;
                        $farmer->save();
                    }else{
                        var_dump($matricule . ' farmer not registered');
                    }
                } catch (\Throwable $th) {

                    var_dump($matricule);
                    var_dump('error');
                }
                // Process the data as required
            }
            
            fclose($file); // Close the CSV file when you're done




        
        return 0;
    }
}
