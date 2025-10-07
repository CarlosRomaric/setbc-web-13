<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;
use App\Models\Delegation;
use Log;
class SyncFarmersDB extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmers:sync';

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
        $filePath = storage_path('farmers_sync_oct_1.csv');

        $delegations = Delegation::all()->pluck('delegation_name', 'identifier')->toArray();

        if (!file_exists($filePath)) {
            $this->error('File not found.');
            return 1;
        }

        $file = fopen($filePath, 'r');
        if ($file === false) {
            $this->error('Unable to open file.');
            return 1;
        }

        // Get the header row
        $header = fgetcsv($file, 1000, ';');
        if ($header === false) {
            $this->error('Unable to read header row.');
            fclose($file);
            return 1;
        }

        // Count the total number of rows
        $totalRows = 0;
        while (fgetcsv($file, 1000, ';') !== false) {
            $totalRows++;
        }
        // Reset the file pointer to the beginning of the file
        rewind($file);
        // Skip the header row again
        fgetcsv($file, 1000, ';');

        // Create a progress bar
        $bar = $this->output->createProgressBar($totalRows);
        $bar->start();

        while (($data = fgetcsv($file, 1000, ';')) !== false) {
            // Combine header and data to create an associative array
            $row = array_combine($header, $data);
            if ($row === false) {
                $this->error('Error combining header and data.');
                continue;
            }

            // Convert associative array to object
            $rowObject = (object) $row;
            // Search for the farmer in the database


            $farmer = Farmer::where('identifier', $rowObject->matricule)->first();

            try {
                if ($farmer === null) {

                    $farmer = new Farmer();
                    $farmer->identifier = $rowObject->matricule;
                    $farmer->lastname = $rowObject->lastname;
                    $farmer->firstname = $rowObject->firstname;
                    $farmer->phone = preg_replace('/^\+225/', '', $rowObject->mobile_phone);
                    //if the phone number starts with 99 dismiss it

                    if (substr($farmer->phone, 0, 2) == '99') {
                        Log::info($farmer->toArray());
                        continue;
                    }

                    $farmer->civility = $rowObject->person_gender_code;

                    if ($rowObject->birth_date != '1') {
                        // Check if date of birth contains the following format 20/06/1981, parse it accordingly
                        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $rowObject->birth_date)) {
                            $dateParts = explode('/', $rowObject->birth_date);
                            $farmer->birthday = $dateParts[2] . '-' . $dateParts[1] . '-' . $dateParts[0];
                        } else {
                            $farmer->birthday = $rowObject->birth_date;
                        }
                    }


                    $farmer->residence = $rowObject->residence;
                    // For delegation_key, get the first 2 digits from the identifier

                    $delegationKey = substr($rowObject->matricule, 0, 2);
                    if ($delegationKey == 15) {
                        $delegationKey = 10;
                    }
                    $farmer->delegation = $delegations[$delegationKey];
                    $farmer->departement = $delegations[$delegationKey];

                    if (!is_null($rowObject->customer_group_id)) {
                        if ($rowObject->customer_group_id == 1) {
                            $farmer->kyc = 1;
                        } else {
                            $farmer->kyc = 0;
                        }
                    } else {
                        if ($rowObject->is_verified == 0) {
                            $farmer->kyc = 0;
                        } elseif ($rowObject->is_verified == 1) {
                            $farmer->kyc = 1;
                        } elseif (is_null($rowObject->is_verified)) {
                            $farmer->kyc = -1;
                        }
                    }



                    $farmer->save();

                } else {



                    if (!is_null($rowObject->customer_group_id)) {
                        if ($rowObject->customer_group_id == 1) {
                            $farmer->kyc = 1;
                        } else {
                            $farmer->kyc = 0;
                        }
                    } else {
                        if ($rowObject->is_verified == 0) {
                            $farmer->kyc = 0;
                        } elseif ($rowObject->is_verified == 1) {
                            $farmer->kyc = 1;
                        } elseif (is_null($rowObject->is_verified)) {
                            $farmer->kyc = -1;
                        }
                    }



                    $farmer->save();
                }
            } catch (\Illuminate\Database\QueryException $e) {
                $this->error('Error: ' . $e->getMessage() . ' Phone: ' . $rowObject->mobile_phone);
            } catch (\Carbon\Exceptions\InvalidFormatException $e) {
                $this->error(json_encode($rowObject));
                $this->error("invaoide date");
                $this->error($rowObject->birth_date);
                $this->error('' . $e->getMessage() . '' . $rowObject->birth_date);
            } catch (\Exception $e) {
                $this->error('Error: ' . $e->getMessage());
            }

            // Advance the progress bar
            $bar->advance();
        }

        fclose($file);
        $bar->finish();
        $this->info("\nSync completed successfully.");
        return 0;
    }
}
