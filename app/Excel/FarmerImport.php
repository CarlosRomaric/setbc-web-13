<?php


namespace App\Excel;


use App\Models\Delegation;
use App\Models\Farmer;
use App\Utilities\IvoryCoastNewNumberingPlan;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;

class FarmerImport implements ToCollection, WithChunkReading, ShouldQueue
{

    public function chunkSize(): int
    {
        return 1000;
    }

    public function collection(Collection $collection)
    {
        foreach ($collection as $key => $item) {
            if ($key != 0) {
                $firstName = $item[0];
                $lastName = $item[1];
                $phone = (new IvoryCoastNewNumberingPlan())->convertNumber($item[2]);
                $birthDay = $item[3];
                $residence = $item[4];
                $username = $item[5];
                $gender = $item[6];
                $matricule = $item[7];
                $matriculeFixed = $item[8];
                $locality = $item[9];

                $delegation = Delegation::query()->where('identifier', '=', substr($item[13], 0, 2))->first();
                $department = $item[14];

                Farmer::updateOrCreate(['identifier' => $matricule], [
                    'identifier'        => $matricule,
                    'civility'          => $gender,
                    'firstname'         => $firstName,
                    'lastname'          => $lastName,
                    'phone'             => $phone,
                    'other_phone'       => null,
                    'birthday'          => date('Y-m-d', strtotime($birthDay)),
                    'residence'         => $residence,
                    'sub_prefecture'    => null,
                    'departement'       => $department,
                    'delegation'        => $delegation ? $delegation->delegation_name : null,
                ]);
            }
        }
    }
}
