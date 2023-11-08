<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\FarmerResource;
use App\Models\Farmer;
use Illuminate\Http\Request;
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

        return FarmerResource::collection($farmers)
            ->additional([
                'success' => true,
                'message' => 'Returned farmers list.'
            ]);
    }

    public function cards(Request $request)
    {
        $identifier = $request->input('identifier');
        $active = $request->input('active'); // Default to false if not provided
    
        $farmer = Farmer::where('identifier', $identifier)->first();
    
        if (!is_null($farmer)) {
    

            if ($active == false) {
                if (strpos($farmer->phone, '99') === 0) {
                    return response()->json([
                        'code' => 200,
                        'message' => 'Farmer is already blocked'
                    ]);
                }
                // Add '99' prefix to phone number
                $farmer->phone = '99' . $farmer->phone;
                $farmer->save();
                return response()->json([
                    'code' => 200,
                    'message' => 'Farmer was deactivated'
                ]);
            } else {

                // Remove '99' prefix if it exists
                $farmer->phone = ltrim($farmer->phone, '99');
                $farmer->save();
                return response()->json([
                    'code' => 200,
                    'message' => 'Farmer was activated'
                ]);
            }
    


        } else {
            return response()->json([
                'code' => 404,
                'message' => 'Farmer not found'
            ], 404);
        }
    }
    

    public function findByIdentifier(Request $request, $identifier)
    {
        $farmer = Farmer::query()
            ->where('phone', '=', $identifier)
            ->orWhere('identifier', '=', $identifier)
            ->where(
                'departement', '=', $request->user()->departement
            )
            ->where(DB::raw("substring(phone,1, 2)"), '!=', '99')
            ->first();

        return (new FarmerResource($farmer))
            ->additional([
                'success' => true,
                'message' => 'Farmer information returned successfully.',
            ]);
    }

}
