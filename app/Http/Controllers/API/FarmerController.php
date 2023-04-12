<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\FarmerResource;
use App\Models\Farmer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
        $farmers = Farmer::query()
            ->orderBy('lastname')
            ->orderBy('firstname')
            ->where(
                'departement', '=', $request->user()->departement
            )
            ->where(DB::raw("substring(phone,1, 2)"), '!=', '99')
            ->paginate($request->get('perPage', 100));

        return FarmerResource::collection($farmers);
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
