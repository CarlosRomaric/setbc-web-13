<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Departement;
use App\Models\Delegation;

class SimboxController extends Controller
{
        /**
     * StorageController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }


    public function me(Request $request)
    {
        $user = auth()->user();
        $user_departement = $user->departement;
        $departement = Departement::where('name',$user_departement)->first();
        $delegation = Delegation::where('identifier',$departement->delegation_id)->get()->first();
        $simboxes = $delegation->simboxes;
        return response()->json($simboxes);
    }
}
