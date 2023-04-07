<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Models\Year;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Log;

class FarmerController extends Controller
{

    /**
     * FarmerController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        Log::info("user department");
        Log::info($request->user()->departement);
        $farmers = Farmer::query()
            ->orderBy('lastname')
            ->orderBy('firstname')
            ->where(
                'departement', '=', $request->user()->departement
            )
            ->get()
            ->transform(function ($farmer) {
                return [
                    'id' => $farmer->id,
                    'identifier' => $farmer->identifier,
                    'agribusiness' => $farmer->agribusiness,
                    'lastname' => $farmer->lastname,
                    'firstname' => $farmer->firstname,
                    'civility' => $farmer->civility,
                    'phone' => $farmer->phone,
                    'birth_place' => $farmer->birth_place,
                    'birthday' => Carbon::parse($farmer->birthday)->format('d/m/Y'),
                    'residence' => $farmer->residence,
                    'delegation' => $farmer->delegation,
                	'departement' => $farmer->departement,
                    'picture' => $farmer->picture,
                    'created_at' => Carbon::parse($farmer->created_at)->format('Y-m-d H:i:s'),
                    'updated_at' => Carbon::parse($farmer->updated_at)->format('Y-m-d H:i:s')
                ];
            });

            Log::info(count($farmers));
        
        return response()->json($farmers, 200);
    }

    public function findByIdentifier(Request $request, $identifier)
    {
        $farmer = Farmer::query()
            ->where('phone', '=', $identifier)
            ->orWhere('identifier', '=', $identifier)
            ->where(
                'departement', '=', $request->user()->departement
            )
            ->get()
            ->filter(fn ($farmer) => !empty($farmer->phone) && substr($farmer->phone, 0, 2) != '99')
            ->transform(function ($farmer) {
                return [
                    'id' => $farmer->id,
                    'identifier' => $farmer->identifier,
                    'agribusiness' => $farmer->agribusiness,
                    'lastname' => $farmer->lastname,
                    'firstname' => $farmer->firstname,
                    'civility' => $farmer->civility,
                    'phone' => $farmer->phone,
                    'birth_place' => $farmer->birth_place,
                    'birthday' => Carbon::parse($farmer->birthday)->format('d/m/Y'),
                    'residence' => $farmer->residence,
                    'delegation' => $farmer->delegation,
                	'departement' => $farmer->departement,
                    'picture' => $farmer->picture,
                    'created_at' => Carbon::parse($farmer->created_at)->format('Y-m-d H:i:s'),
                    'updated_at' => Carbon::parse($farmer->updated_at)->format('Y-m-d H:i:s')
                ];
            })->first();

        return response()->json([
            'success' => true,
            'message' => 'Farmers list returned successfully.',
            'data' => $farmer
        ]);
    }


}
