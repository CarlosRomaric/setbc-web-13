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
        $this->store();
        $this->end = Carbon::now()->format('d/m/Y H:i:s');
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
                $item = $this->currentItem;
                // Check if all required values are present
                if (count($item) >= 16) {
                    $matricule = isset($item[7]) ? $item[7] : null;
                    $matriculeFixed = isset($item[8]) ? $item[8] : null;
                    $firstName = isset($item[0]) ? $item[0] : null;
                    $lastName = isset($item[1]) ? $item[1] : null;
                    $phone = isset($item[2]) ? (new IvoryCoastNewNumberingPlan())->convertNumber($item[2]) : null;
                    $birthDay = isset($item[3]) ? $item[3] : null;
                    $residence = isset($item[4]) ? $item[4] : null;
                    $username = isset($item[5]) ? $item[5] : null;
                    $gender = isset($item[6]) ? $item[6] : null;
                    $locality = isset($item[9]) ? $item[9] : null;
                    $delegation = isset($delegations[$item[14]]) ? $delegations[$item[14]] : null;
                    $department = isset($item[15]) ? $item[15] : null;
    
                    // Check if any required value is empty or null
                    if (!empty($matricule)) {
                        $farmer = Farmer::updateOrCreate(['identifier' => $matricule], [
                            'identifier'             => $matricule,
                            'matricule_fixed'        => $matriculeFixed,
                            'civility'               => $gender,
                            'firstname'              => $firstName,
                            'lastname'               => $lastName,
                            'phone'                  => $phone,
                            'other_phone'            => null,
                            'birthday'               => $birthDay ? date('Y-m-d', strtotime($birthDay)) : null,
                            'residence'              => $residence,
                            'sub_prefecture'         => null,
                            'departement'            => $department,
                            'delegation'             => $delegation,
                        ]);
    
                        Log::info($farmer);
                        $this->excuted[] = $farmer;
                        $this->totalInserted++;
                    } else {
                        $this->errors[] = "Some required values are missing for item at index {$key}.";
                    }
                } else {
                    $this->errors[] = "Item at index {$key} does not have all the required values.";
                }
    
                Log::info($key);
            }
    
        } catch (Exception $e) {
            Log::info("inside exception");
            Log::info($e->getMessage());
        }
    }
    


}
