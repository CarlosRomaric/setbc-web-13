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
     * The number of seconds the job can run before timing out.
     */
    public $timeout = 1800; // 30 minutes
    
    /**
     * The maximum number of unhandled exceptions to allow before failing.
     */
    public $maxExceptions = 3;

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
        // Increase memory limit for this job
        ini_set('memory_limit', '1024M');
        
        Log::info("========== FARMER IMPORT JOB START ==========");
        Log::info("Description: " . $this->description);
        Log::info("Data rows to process: " . count($this->data));
        Log::info("Start time: " . $this->start);
        Log::info("Initial memory usage: " . memory_get_usage(true) / 1024 / 1024 . " MB");
        Log::info("Memory limit: " . ini_get('memory_limit'));
        
        $this->store();
        
        $this->end = Carbon::now()->format('d/m/Y H:i:s');
        
        Log::info("========== FARMER IMPORT JOB SUMMARY ==========");
        Log::info("Total inserted: " . $this->totalInserted);
        Log::info("Total errors: " . count($this->errors));
        Log::info("End time: " . $this->end);
        Log::info("Final memory usage: " . memory_get_usage(true) / 1024 / 1024 . " MB");
        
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
        // Load delegations once (small dataset - less than 20 items)
        $delegations = Delegation::all()->pluck('delegation_name', 'identifier')->toArray();
        Log::info('Loaded delegations: ' . count($delegations));
    
        // Debug counters
        $debugCounters = [
            'total_processed' => 0,
            'empty_matricule' => 0,
            'phone_starts_with_99' => 0,
            'farmer_already_exists' => 0,
            'farmer_created' => 0,
            'farmer_updated' => 0,
            'database_errors' => 0,
            'date_format_errors' => 0,
            'general_errors' => 0
        ];
    
        try {
            $batchSize = 25; // Reduced batch size for better memory management
            $processedCount = 0;
            
            // Early check - if data is empty, dd immediately
            // if (empty($this->data) || count($this->data) == 0) {
            //     dd([
            //         'cause' => 'Data array is empty',
            //         'data_count' => count($this->data),
            //         'data_type' => gettype($this->data),
            //         'data_value' => $this->data
            //     ]);
            // }
            
            Log::info("About to process " . count($this->data) . " items");
            
            foreach ($this->data as $key => $item) {
                $debugCounters['total_processed']++;
                $this->currentItem = $item;
                $row = $this->currentItem;
                
                // Simplified logging for monitoring
                if ($key < 3 || $key % 100 == 0) { // Only log first 3 and every 100th item
                    Log::info("Processing item at index {$key}:");
                    if (is_array($row)) {
                        Log::info("Row[8] matricule: '" . (isset($row[8]) ? $row[8] : 'NOT SET') . "'");
                        Log::info("Row[0] firstname: '" . (isset($row[0]) ? $row[0] : 'NOT SET') . "'");
                        Log::info("Row[1] lastname: '" . (isset($row[1]) ? $row[1] : 'NOT SET') . "'");
                    }
                }
                
                // Clear row object after each iteration to save memory
                // CSV columns: firstname,lastname,mobile_phone,birth_date,residence,person_gender_code,kyc_ok,active,matricule,is_verified,customer_group_id,has_card
                $rowObject = (object) [
                    'matricule' => isset($row[8]) ? trim($row[8]) : null,        // Column 8: matricule
                    'firstname' => isset($row[0]) ? trim($row[0]) : null,        // Column 0: firstname
                    'lastname' => isset($row[1]) ? trim($row[1]) : null,         // Column 1: lastname
                    'mobile_phone' => isset($row[2]) ? trim($row[2]) : null,     // Column 2: mobile_phone
                    'birth_date' => isset($row[3]) ? trim($row[3]) : null,       // Column 3: birth_date
                    'residence' => isset($row[4]) ? trim($row[4]) : null,        // Column 4: residence
                    'person_gender_code' => isset($row[5]) ? trim($row[5]) : null, // Column 5: person_gender_code (FIXED: was 6)
                    'customer_group_id' => isset($row[10]) ? trim($row[10]) : null, // Column 10: customer_group_id (FIXED: was 16)
                    'is_verified' => isset($row[9]) ? trim($row[9]) : null       // Column 9: is_verified (FIXED: was 17)
                ];
                
                // dd() if we see multiple rows with same matricule "1"
                // if ($rowObject->matricule === "1" && $debugCounters['total_processed'] > 1) {
                //     dd([
                //         'cause' => 'Multiple farmers with matricule "1" - CSV column mapping issue',
                //         'current_row_index' => $key,
                //         'total_processed' => $debugCounters['total_processed'],
                //         'raw_row_data' => $row,
                //         'row_count' => count($row),
                //         'matricule_from_row_7' => $row[7] ?? 'NOT SET',
                //         'all_row_values' => $row,
                //         'suggested_fix' => 'Check if matricule is in a different column index',
                //         'debug_counters' => $debugCounters
                //     ]);
                // }

                if (empty($rowObject->matricule)) {
                    $debugCounters['empty_matricule']++;
                    $this->errors[] = "Missing matricule for item at index {$key}.";
                    
                    // dd() for empty matricule on first occurrence
                    // if ($debugCounters['empty_matricule'] == 1) {
                    //     Log::error("DEBUGGING: First empty matricule at index {$key}");
                    //     Log::error("Raw row data: " . json_encode($row));
                    //     Log::error("Row object matricule: '" . $rowObject->matricule . "'");
                    //     dd([
                    //         'cause' => 'Empty matricule',
                    //         'index' => $key,
                    //         'raw_row' => $row,
                    //         'matricule_value' => $rowObject->matricule,
                    //         'debug_counters' => $debugCounters
                    //     ]);
                    // }
                    
                    unset($rowObject, $row); // Free memory
                    continue;
                }
                
                try {
                    // Use count() method for more reliable existence check
                    $farmerExists = Farmer::where('identifier', $rowObject->matricule)->exists();
                    $farmer = null;
                    
                    if ($farmerExists) {
                        $farmer = Farmer::where('identifier', $rowObject->matricule)->first();
                    }
                    
                    // Debug the farmer query result for first few rows
                    if ($key < 3) { // Log first 3 to verify fix
                        Log::info("Matricule '{$rowObject->matricule}' exists in DB: " . ($farmerExists ? 'YES' : 'NO'));
                    }
                    
                    // dd() to debug the existence check issue
                    // if ($key == 1 && $rowObject->matricule === "1") { // Debug the second occurrence of matricule "1"
                    //     dd([
                    //         'cause' => 'Debugging farmer existence check for matricule "1"',
                    //         'matricule' => $rowObject->matricule,
                    //         'farmer_exists_result' => $farmerExists,
                    //         'farmer_object' => $farmer,
                    //         'farmer_is_null' => ($farmer === null),
                    //         'database_count' => Farmer::count(),
                    //         'specific_count' => Farmer::where('identifier', $rowObject->matricule)->count(),
                    //         'all_farmers' => Farmer::all()->toArray(),
                    //         'debug_counters' => $debugCounters
                    //     ]);
                    // }
                    
                    // Use the more reliable existence check
                    if (!$farmerExists) {
                        $debugCounters['farmer_created']++; // Track creation attempts
                        
                        // Create new farmer
                        $farmer = new Farmer();
                        $farmer->identifier = $rowObject->matricule;
                        $farmer->lastname = $rowObject->lastname;
                        $farmer->firstname = $rowObject->firstname;
                        
                        // Process phone number
                        $phone = '';
                        if (!empty($rowObject->mobile_phone)) {
                            $phone = preg_replace('/^\+225/', '', $rowObject->mobile_phone);
                        }
                        
                        // Skip if phone is empty or starts with 99
                        if (empty($phone) || substr($phone, 0, 2) == '99') {
                            $debugCounters['phone_starts_with_99']++;
                            $skipReason = empty($phone) ? 'empty phone' : 'phone starts with 99';
                            Log::info("Skipping farmer with {$skipReason}: " . $rowObject->matricule);
                            
                            // dd() for phone issues on first occurrence
                            // if ($debugCounters['phone_starts_with_99'] == 1) {
                            //     dd([
                            //         'cause' => 'Phone issue: ' . $skipReason,
                            //         'index' => $key,
                            //         'matricule' => $rowObject->matricule,
                            //         'raw_phone' => $rowObject->mobile_phone,
                            //         'processed_phone' => $phone,
                            //         'debug_counters' => $debugCounters
                            //     ]);
                            // }
                            
                            unset($rowObject, $row, $farmer); // Free memory
                            continue;
                        }
                        
                        // Additional validation - check if phone looks valid (minimum 8 digits)
                        if (strlen($phone) < 8) {
                            $debugCounters['phone_starts_with_99']++;
                            Log::info("Skipping farmer with too short phone ({$phone}): " . $rowObject->matricule);
                            
                            // dd() for short phone on first occurrence
                            // if ($debugCounters['phone_starts_with_99'] == 2) { // Use 2 since we might have already used 1 above
                            //     dd([
                            //         'cause' => 'Phone too short (less than 8 digits)',
                            //         'index' => $key,
                            //         'matricule' => $rowObject->matricule,
                            //         'raw_phone' => $rowObject->mobile_phone,
                            //         'processed_phone' => $phone,
                            //         'phone_length' => strlen($phone),
                            //         'debug_counters' => $debugCounters
                            //     ]);
                            // }
                            
                            unset($rowObject, $row, $farmer); // Free memory
                            continue;
                        }
                        $farmer->phone = $phone;
                        
                        $farmer->civility = $rowObject->person_gender_code;
                        
                        // Process birth date
                        if (!empty($rowObject->birth_date) && $rowObject->birth_date != '1') {
                            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $rowObject->birth_date)) {
                                $dateParts = explode('/', $rowObject->birth_date);
                                $farmer->birthday = $dateParts[2] . '-' . $dateParts[1] . '-' . $dateParts[0];
                            } else {
                                $farmer->birthday = $rowObject->birth_date;
                            }
                        }
                        
                        $farmer->residence = $rowObject->residence;
                        
                        // Process delegation
                        $delegationKey = substr($rowObject->matricule, 0, 2);
                        if ($delegationKey == 15) {
                            $delegationKey = 10;
                        }
                        
                        $farmer->delegation = $delegations[$delegationKey] ?? null;
                        $farmer->departement = $delegations[$delegationKey] ?? null;
                        
                        // Process KYC status
                        if (!is_null($rowObject->customer_group_id)) {
                            $farmer->kyc = ($rowObject->customer_group_id == 1) ? 1 : 0;
                        } else {
                            if ($rowObject->is_verified == 0) {
                                $farmer->kyc = 0;
                            } elseif ($rowObject->is_verified == 1) {
                                $farmer->kyc = 1;
                            } else {
                                $farmer->kyc = -1;
                            }
                        }
                        
                        $farmer->save();
                        $this->totalInserted++;
                        
                        Log::info("NEW FARMER CREATED: {$farmer->identifier} - Total inserted now: {$this->totalInserted}");
                        
                        // Only store farmer ID instead of full object to save memory
                        // Limit to 1000 IDs to prevent memory issues
                        if (count($this->excuted) < 1000) {
                            $this->excuted[] = $farmer->id;
                        }
                        
                    } else {
                        $debugCounters['farmer_already_exists']++;
                        
                        // dd() for existing farmer on first 10 occurrences to see pattern
                        if ($debugCounters['farmer_already_exists'] <= 10) {
                            Log::warning("DEBUGGING: Farmer already exists #{$debugCounters['farmer_already_exists']}: {$rowObject->matricule}");
                        }
                        
                        // dd() after processing several existing farmers
                        // if ($debugCounters['farmer_already_exists'] == 10) {
                        //     dd([
                        //         'cause' => 'Multiple farmers already exist in database',
                        //         'total_existing_found' => $debugCounters['farmer_already_exists'],
                        //         'sample_matricule' => $rowObject->matricule,
                        //         'sample_farmer_id' => $farmer->id,
                        //         'debug_counters' => $debugCounters,
                        //         'message' => 'All or most farmers in the import file already exist in the database'
                        //     ]);
                        // }
                        
                        // Update existing farmer's KYC status only
                        if (!is_null($rowObject->customer_group_id)) {
                            $farmer->kyc = ($rowObject->customer_group_id == 1) ? 1 : 0;
                        } else {
                            if ($rowObject->is_verified == 0) {
                                $farmer->kyc = 0;
                            } elseif ($rowObject->is_verified == 1) {
                                $farmer->kyc = 1;
                            } else {
                                $farmer->kyc = -1;
                            }
                        }
                        
                        $farmer->save();
                        $debugCounters['farmer_updated']++;
                        
                        Log::info("EXISTING FARMER UPDATED: {$farmer->identifier} - KYC status updated");
                        
                        // Only store farmer ID if we haven't reached the limit
                        if (count($this->excuted) < 1000) {
                            $this->excuted[] = $farmer->id;
                        }
                    }
                    
                    $processedCount++;
                    
                    // Force garbage collection every batch to free memory
                    if ($processedCount % $batchSize == 0) {
                        gc_collect_cycles();
                        Log::info("Processed {$processedCount} farmers, memory usage: " . memory_get_usage(true) / 1024 / 1024 . " MB");
                    }
                    
                } catch (\Illuminate\Database\QueryException $e) {
                    $debugCounters['database_errors']++;
                    $this->errors[] = 'Database Error: ' . $e->getMessage() . ' Matricule: ' . $rowObject->matricule;
                    Log::error('Database Error: ' . $e->getMessage() . ' Matricule: ' . $rowObject->matricule);
                    
                    // dd() for first database error
                    // if ($debugCounters['database_errors'] == 1) {
                    //     dd([
                    //         'cause' => 'Database error',
                    //         'error_message' => $e->getMessage(),
                    //         'matricule' => $rowObject->matricule,
                    //         'farmer_data' => $rowObject,
                    //         'debug_counters' => $debugCounters
                    //     ]);
                    // }
                } catch (\Carbon\Exceptions\InvalidFormatException $e) {
                    $debugCounters['date_format_errors']++;
                    $this->errors[] = 'Invalid date format for matricule: ' . $rowObject->matricule . ', birth_date: ' . $rowObject->birth_date;
                    Log::error('Invalid date format for matricule: ' . $rowObject->matricule);
                    
                    // dd() for first date format error
                    // if ($debugCounters['date_format_errors'] == 1) {
                    //     dd([
                    //         'cause' => 'Invalid date format',
                    //         'matricule' => $rowObject->matricule,
                    //         'birth_date' => $rowObject->birth_date,
                    //         'debug_counters' => $debugCounters
                    //     ]);
                    // }
                } catch (\Exception $e) {
                    $debugCounters['general_errors']++;
                    $this->errors[] = 'Error processing matricule ' . $rowObject->matricule . ': ' . $e->getMessage();
                    Log::error('General Error for matricule ' . $rowObject->matricule . ': ' . $e->getMessage());
                    
                    // dd() for first general error
                    // if ($debugCounters['general_errors'] == 1) {
                    //     dd([
                    //         'cause' => 'General exception',
                    //         'error_message' => $e->getMessage(),
                    //         'matricule' => $rowObject->matricule,
                    //         'debug_counters' => $debugCounters,
                    //         'stack_trace' => $e->getTraceAsString()
                    //     ]);
                    // }
                }
                
                // Free memory after processing each row
                unset($rowObject, $row, $farmer);
            }
            
            // Clear data array to free memory
            $this->data = [];
            
            // Final debug summary
            Log::info("========== FINAL DEBUG SUMMARY ==========");
            Log::info("Debug counters: " . json_encode($debugCounters));
            Log::info("Expected total inserted: " . $this->totalInserted);
            
            // If very few or no farmers were inserted, show comprehensive debug info
            if ($this->totalInserted <= 1) {
                Log::error("CRITICAL: Very few farmers inserted. Debug details:");
                foreach ($debugCounters as $key => $count) {
                    Log::error("- {$key}: {$count}");
                }
                
                // dd() if no new farmers were created but existing ones were found
                // if ($debugCounters['farmer_created'] == 0 && $debugCounters['farmer_already_exists'] > 0) {
                //     dd([
                //         'cause' => 'All farmers already exist in database - no new insertions needed',
                //         'total_processed' => $debugCounters['total_processed'],
                //         'existing_farmers_found' => $debugCounters['farmer_already_exists'],
                //         'farmers_updated' => $debugCounters['farmer_updated'],
                //         'farmers_created' => $debugCounters['farmer_created'],
                //         'empty_matricule' => $debugCounters['empty_matricule'],
                //         'phone_starts_with_99' => $debugCounters['phone_starts_with_99'],
                //         'total_inserted_counter' => $this->totalInserted,
                //         'debug_counters' => $debugCounters,
                //         'message' => 'Import file contains farmers that already exist in the database. Only KYC status was updated.'
                //     ]);
                // }
                
                // dd() if no farmers were processed at all
                // if ($debugCounters['total_processed'] == 0) {
                //     dd([
                //         'cause' => 'No farmers processed - data might be empty',
                //         'data_count' => count($this->data),
                //         'debug_counters' => $debugCounters
                //     ]);
                // }
            }
            
            // Final garbage collection
            gc_collect_cycles();
            Log::info("Final memory usage: " . memory_get_usage(true) / 1024 / 1024 . " MB");
    
        } catch (Exception $e) {
            Log::error("Exception in store method: " . $e->getMessage());
            $this->errors[] = "Exception: " . $e->getMessage();
            
            // dd() for main method exception
            // dd([
            //     'cause' => 'Exception in main store method',
            //     'error_message' => $e->getMessage(),
            //     'stack_trace' => $e->getTraceAsString()
            // ]);
        }
    }
    


}
