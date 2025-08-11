<?php


namespace App\Jobs;


use App\Mail\FarmerImportedMail;
use App\Models\Delegation;
use App\Models\Departement;

use App\Models\Farmer;
use App\Utilities\IvoryCoastNewNumberingPlan;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Log;
class FarmerImportJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $data;
    public $description;
    public $headers;
    public $currentItem;
    public $totalInserted = 0;
    public $excuted = [];
    public $errors = [];
    public $start;
    public $end;

    /**
     * FarmerImportJob constructor.
     * @param $data
     * @param $description
     */
    public function __construct($data, $description)
    {
        //unset($data[0]);
        $this->data = $data;
        $this->description = $description;
        $this->start = Carbon::now()->format('d/m/Y H:i:s');
    }

    public function handle()
    {
        Log::info("========== FARMER IMPORT JOB START ==========");
        Log::info("Description: " . $this->description);
        Log::info("Data rows to process: " . count($this->data));
        Log::info("Start time: " . $this->start);
        
        $this->store();
        
        $this->end = Carbon::now()->format('d/m/Y H:i:s');
        
        Log::info("========== FARMER IMPORT JOB SUMMARY ==========");
        Log::info("Total inserted: " . $this->totalInserted);
        Log::info("Total errors: " . count($this->errors));
        Log::info("End time: " . $this->end);
        
        if (count($this->errors) > 0) {
            Log::warning("Import errors encountered:");
            foreach (array_slice($this->errors, 0, 10) as $error) {
                Log::warning("- " . $error);
            }
            if (count($this->errors) > 10) {
                Log::warning("... and " . (count($this->errors) - 10) . " more errors");
            }
        }
        
        Log::info("========== FARMER IMPORT JOB END ==========");
        
        // Mail::to('ekjd06@yahoo.fr')
        //     ->cc('diabate.ci@gmail.com')
        //     ->send(new FarmerImportedMail($this->excuted, $this->totalInserted, $this->errors, $this->description, $this->start, $this->end));
    }

    public function store()
    {
        $delegations = Delegation::all()->pluck('delegation_name', 'identifier')->toArray();
    
        try {
            foreach ($this->data as $key => $item) {
                $this->currentItem = explode(";", $item[0]);
                $row = $this->currentItem;
                
                // Assuming CSV header matches SyncFarmersDB format
                // Map indices to field names based on expected CSV structure
                $rowObject = (object) [
                    'matricule' => isset($row[7]) ? $row[7] : null,
                    'firstname' => isset($row[0]) ? $row[0] : null,
                    'lastname' => isset($row[1]) ? $row[1] : null,
                    'mobile_phone' => isset($row[2]) ? $row[2] : null,
                    'birth_date' => isset($row[3]) ? $row[3] : null,
                    'residence' => isset($row[4]) ? $row[4] : null,
                    'person_gender_code' => isset($row[6]) ? $row[6] : null,
                    'customer_group_id' => isset($row[16]) ? $row[16] : null,
                    'is_verified' => isset($row[17]) ? $row[17] : null
                ];
                
                if (empty($rowObject->matricule)) {
                    $this->errors[] = "Missing matricule for item at index {$key}.";
                    continue;
                }
                
                // Search for the farmer in the database
                $farmer = Farmer::where('identifier', $rowObject->matricule)->first();
                
                try {
                    if ($farmer === null) {
                        $farmer = new Farmer();
                        $farmer->identifier = $rowObject->matricule;
                        $farmer->lastname = $rowObject->lastname;
                        $farmer->firstname = $rowObject->firstname;
                        
                        // Process phone number
                        $phone = preg_replace('/^\+225/', '', $rowObject->mobile_phone);
                        // Skip if phone starts with 99
                        if (substr($phone, 0, 2) == '99') {
                            Log::info('Skipping farmer with phone starting with 99: ' . json_encode($rowObject));
                            continue;
                        }
                        $farmer->phone = $phone;
                        
                        $farmer->civility = $rowObject->person_gender_code;
                        
                        // Process birth date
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
                        $farmer->delegation = isset($delegations[$delegationKey]) ? $delegations[$delegationKey] : null;
                        $farmer->departement = isset($delegations[$delegationKey]) ? $delegations[$delegationKey] : null;
                        
                        // Process KYC status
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
                        $this->excuted[] = $farmer;
                        $this->totalInserted++;
                        
                    } else {
                        // Update existing farmer's KYC status only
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
                        $this->excuted[] = $farmer;
                    }
                } catch (\Illuminate\Database\QueryException $e) {
                    $this->errors[] = 'Database Error: ' . $e->getMessage() . ' Phone: ' . $rowObject->mobile_phone;
                    Log::error('Database Error: ' . $e->getMessage() . ' Phone: ' . $rowObject->mobile_phone);
                } catch (\Carbon\Exceptions\InvalidFormatException $e) {
                    $this->errors[] = 'Invalid date format for matricule: ' . $rowObject->matricule . ', birth_date: ' . $rowObject->birth_date;
                    Log::error('Invalid date format: ' . json_encode($rowObject));
                } catch (\Exception $e) {
                    $this->errors[] = 'Error: ' . $e->getMessage();
                    Log::error('General Error: ' . $e->getMessage());
                }
                
                Log::info('Processed farmer at index: ' . $key);
            }
    
        } catch (Exception $e) {
            Log::error("Exception in store method: " . $e->getMessage());
            $this->errors[] = "Exception: " . $e->getMessage();
        }
    }
    


}
