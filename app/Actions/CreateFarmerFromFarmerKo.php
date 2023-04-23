<?php


namespace App\Actions;

use App\Models\Farmer;
use App\Models\FarmerKo;

final class CreateFarmerFromFarmerKo
{
    public function run(FarmerKo $farmerKo)
    {
        return Farmer::create([
            'identifier' => $farmerKo->identifier,
            'firstname' => $farmerKo->firstname,
            'lastname' => $farmerKo->lastname,
            'civility' => $farmerKo->civility,
            'phone' => $farmerKo->phone,
            'birthday' => $farmerKo->birthday,
            'birth_place' => $farmerKo->birth_place,
            'other_phone' => $farmerKo->other_phone,
            'older_phone' => $farmerKo->older_phone,
            'delegation' => $farmerKo->delegation,
            'departement' => $farmerKo->departement,
            'sub_prefecture' => $farmerKo->sub_prefecture,
            'residence' => $farmerKo->residence,
        ]);
    }
}
