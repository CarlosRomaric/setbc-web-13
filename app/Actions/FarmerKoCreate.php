<?php


namespace App\Actions;


use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\FarmerKo;
use Carbon\Carbon;
use Illuminate\Http\Request;
use DateTime;

final class FarmerKoCreate
{
    public function run(Request $request)
    {
        $phone = str_replace('+225','',$request->get('phone'));

        $delegation = Delegation::query()
            ->where('identifier', substr($request->get('matricule'), 0, 2))
            ->first();

        $departement = Departement::query()
            ->where('code_ccc', substr($request->get('matricule'), 2, 2))
            ->first();

        $birthDate = $this->checkDateFormat($request->get('birthDate'));


        Farmer::create([
            'identifier' => $request->get('matricule'),
            'firstname' => $request->get('firstName'),
            'lastname' => $request->get('lastName'),
            'civility' => $request->get('gender'),
            'phone' => $phone,
            'birthday' => $birthDate,
            'birth_place' => $request->get('birthPlace'),
            'other_phone' => remove_telephone_code($request->get('other_phone')),
            'older_phone' => remove_telephone_code($request->get('older_phone')),
            'sub_prefecture' => $request->get('sub_prefecture'),
            'residence' => $request->get('residence'),
            'delegation' => $delegation ? $delegation->delegation_name : null,
            'departement' => $departement ? $departement->name : null,
        ]);



        return FarmerKo::create([
            'identifier' => $request->get('matricule'),
            'firstname' => $request->get('firstName'),
            'lastname' => $request->get('lastName'),
            'civility' => $request->get('gender'),
            'phone' => $phone,
            'birthday' => $birthDate,
            'birth_place' => $request->get('birthPlace'),
            'other_phone' => remove_telephone_code($request->get('other_phone')),
            'older_phone' => remove_telephone_code($request->get('older_phone')),
            'sub_prefecture' => $request->get('sub_prefecture'),
            'residence' => $request->get('residence'),
            'delegation' => $delegation ? $delegation->delegation_name : null,
            'departement' => $departement ? $departement->name : null,
            'type' => 'INEXISTANT',
        ]);
    }

    public function checkDateFormat($date)
    {
        $format1 = 'Y-m-d'; // Format: 1968-03-25
        $format2 = 'd/m/Y'; // Format: 25/03/1968
    
        $dateObj = DateTime::createFromFormat($format1, $date);
        if ($dateObj !== false) {
            // Date is already in the correct format
            return $date;
        }
    
        $dateObj = DateTime::createFromFormat($format2, $date);
        if ($dateObj !== false) {
            // Date is in the alternative format, convert it
            return $dateObj->format($format1);
        }
    
        // Invalid date format, do nothing
        return $date;
    }
    
}
