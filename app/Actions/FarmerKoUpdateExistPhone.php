<?php


namespace App\Actions;


use App\Models\Delegation;
use App\Models\Departement;
use App\Models\FarmerKo;
use Illuminate\Http\Request;

final class FarmerKoUpdateExistPhone
{
    public function run(Request $request)
    {
        $delegation = Delegation::query()
            ->where('identifier', substr($request->get('identifier'), 0, 2))
            ->first();

        $departement = Departement::query()
            ->where('code_ccc', substr($request->get('identifier'), 2, 2))
            ->first();

        return FarmerKo::updateOrCreate(['phone' => $request->get('phone')], [
            'identifier' => $request->get('matricule'),
            'firstname' => $request->get('firstname'),
            'lastname' => $request->get('lastname'),
            'civility' => $request->get('civility'),
            'birthday' => $request->get('birthday'),
            'birth_place' => $request->get('birth_place'),
            'other_phone' => $request->get('other_phone'),
            'older_phone' => $request->get('older_phone'),
            'sub_prefecture' => $request->get('sub_prefecture'),
            'residence' => $request->get('residence'),
            'delegation' => $delegation ? $delegation->name : null,
            'departement' => $departement ? $departement->name : null,
            'type' => 'DOUBLON',
        ]);
    }
}
