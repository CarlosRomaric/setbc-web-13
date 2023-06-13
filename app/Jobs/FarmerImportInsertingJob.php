<?php


namespace App\Jobs;


use App\Models\Delegation;
use App\Models\Farmer;
use App\Utilities\IvoryCoastNewNumberingPlan;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;


class FarmerImportInsertingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $data;

    /**
     * FarmerImportJob constructor.
     * @param $data
     */
    public function __construct($data)
    {
        $this->data = explode(";", $data[0]);
    }

    public function handle()
    {
        $this->insert();
    }

    public function insert()
    {
        try {

            $matricule = $this->data[7];
            $matriculeFixed = $this->data[8];

            $firstName = $this->data[0];
            $lastName = $this->data[1];
            $phone = (new IvoryCoastNewNumberingPlan())->convertNumber($this->data[2]);
            $birthDay = $this->data[3];
            $residence = $this->data[4];
            $username = $this->data[5];
            $gender = $this->data[6];
            $locality = $this->data[9];

            $delegation = Delegation::query()->where('identifier', '=', substr($this->data[13], 0, 2))->first();
            $department = $this->data[14];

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
                'delegation'             => $delegation ? $delegation->delegation_name : null,
            ]);

        } catch (Exception $e) {
            Log::error($e->getMessage());
            Log::info(json_encode($this->data));
        }
    }
}
