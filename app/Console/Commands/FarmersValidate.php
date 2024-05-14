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
        $csvFilePath = storage_path('farmers_data.csv'); // Adjust the file path as needed
        $file = fopen($csvFilePath, 'r');
        if (!$file) {
            die("Failed to open the CSV file.");
        }
        $i=0;


            while (($data = fgetcsv($file)) !== false) {
                if($i != 0)
                {
                    try {
                        $data = $data[0];
                        $data = explode(';',$data);
                        $matricule = str_replace('"','',$data[0]);
                        $phone = $data[4];
                        $phone = str_replace("+","",$phone);
                        if (substr($phone, 0, 3) === '225') {
                            $phone = substr($phone, 3); // Remove the first 3 characters
                        }                    
                        $farmer = Farmer::where('identifier',$matricule)->get()->first();
                        
                        if(!is_null($farmer))
                        {
                            if($data[10]=='kyc_sans_pieces')
                            {
                                $phone = '99'.$phone;
                            }
    
                            $farmer->phone = $phone;
                            $farmer->save();
                            
                        }else{
                            var_dump($matricule . ' farmer not registered');
                            $new_farmer = new Farmer();
                            $new_farmer->identifier = $matricule;
                            $new_farmer->firstname = $data[2];
                            $new_farmer->lastname = $data[3];
                            $new_farmer->phone = $phone;

                            $dr = $data[9];
                            if (substr($dr, 0, 3) === 'DR ') {
                                $dr = substr($dr, 3); // Remove the first 3 characters
                            }

                            $departement = $data[8];
                            if (substr($departement, 0, 3) === 'DR ') {
                                $departement = substr($departement, 3); // Remove the first 3 characters
                            }
                            $new_farmer->delegation  = $dr;
                            $new_farmer->departement = $departement;
                            $result = $new_farmer->save();
                        }
                    } catch (\Throwable $th) {
                        var_dump('error: ' . $th->getMessage()); // Displaying the error message
                        var_dump($matricule);
                        var_dump('error');
                    }
                    
                }
                $i=$i+1;
                // Process the data as required
            }
            
            fclose($file); // Close the CSV file when you're done




        
        return 0;
    }
}

