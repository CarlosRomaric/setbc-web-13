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
        Mail::to('ekjd06@yahoo.fr')
            ->cc('diabate.ci@gmail.com')
            ->send(new FarmerImportedMail($this->excuted, $this->totalInserted, $this->errors, $this->description, $this->start, $this->end));
    }

    public function store()
    {
        $delegations = Delegation::all()->pluck('delegation_name', 'identifier')->toArray();


        try {

            foreach ($this->data as $key => $item) {
                $this->currentItem = explode(";",$item[0]);
                $item = $this->currentItem;
                
                if (true) {

                    $matricule = $item[7];
                    $matriculeFixed = $item[8];
                    $firstName = $item[0];
                    $lastName = $item[1];
                    $phone = (new IvoryCoastNewNumberingPlan())->convertNumber($item[2]);
                    $birthDay = $item[3];
                    $residence = $item[4];
                    $username = $item[5];
                    $gender = $item[6];
                    $locality = $item[9];
                    $delegation =  $delegations[substr($item[13], 0, 2)];
                    $department = $item[15];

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
                }
            }

        } catch (Exception $e) {
            Log::info("inside exception");
            Log::info($e->getMessage());
            array_push($this->errors, [
                'matricule' => array_key_exists(7, $this->currentItem) ? $this->currentItem[7] : json_encode($this->currentItem),
                'message' => $e->getMessage()
            ]);

            $this->store();
        }
    }
}
