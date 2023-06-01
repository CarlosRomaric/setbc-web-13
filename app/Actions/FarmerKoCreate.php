<?php


namespace App\Actions;


use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\FarmerKo;
use Carbon\Carbon;
use Illuminate\Http\Request;

final class FarmerKoCreate
{
    public function run(Request $request)
    {
        $delegation = Delegation::query()
            ->where('identifier', substr($request->get('matricule'), 0, 2))
            ->first();

        $departement = Departement::query()
            ->where('code_ccc', substr($request->get('matricule'), 2, 2))
            ->first();

        Farmer::create([
            'identifier' => $request->get('matricule'),
            'firstname' => $request->get('firstName'),
            'lastname' => $request->get('lastName'),
            'civility' => $request->get('gender'),
            'phone' => $request->get('phone'),
            'birthday' => is_date_valid($request->get('birthDate')) ? Carbon::createFromFormat('d/m/Y', $request->get('birthDate'))->format('Y-m-d') : null,
            'birth_place' => $request->get('birthPlace'),
            'other_phone' => remove_telephone_code($request->get('other_phone')),
            'older_phone' => remove_telephone_code($request->get('older_phone')),
            'sub_prefecture' => $request->get('sub_prefecture'),
            'residence' => $request->get('residence'),
            'delegation' => $delegation ? $delegation->name : null,
            'departement' => $departement ? $departement->name : null,
        ]);

        return FarmerKo::create([
            'identifier' => $request->get('matricule'),
            'firstname' => $request->get('firstName'),
            'lastname' => $request->get('lastName'),
            'civility' => $request->get('gender'),
            'phone' => $request->get('phone'),
            'birthday' => is_date_valid($request->get('birthDate')) ? Carbon::createFromFormat('d/m/Y', $request->get('birthDate'))->format('Y-m-d') : null,
            'birth_place' => $request->get('birthPlace'),
            'other_phone' => remove_telephone_code($request->get('other_phone')),
            'older_phone' => remove_telephone_code($request->get('older_phone')),
            'sub_prefecture' => $request->get('sub_prefecture'),
            'residence' => $request->get('residence'),
            'delegation' => $delegation ? $delegation->name : null,
            'departement' => $departement ? $departement->name : null,
            'type' => 'INEXISTANT',
        ]);
    }
}
