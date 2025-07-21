<?php

namespace App\Http\Controllers\API;

use App\Models\User;
use App\Models\Farmer;
use App\Jobs\FarmerSyncJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Resources\FarmerResource;
use Illuminate\Support\Facades\Validator;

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
                'departement',
                '=',
                $request->user()->departement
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
                'departement',
                '=',
                $request->user()->departement
            )
            ->where(DB::raw("substring(phone,1, 2)"), '!=', '99')
            ->first();

        return (new FarmerResource($farmer))
            ->additional([
                'success' => true,
                'message' => 'Farmer information returned successfully.',
            ]);
    }


    public function syncFarmer(Request $request)
    {
        // dd($request->all());
        $validator = Validator::make($request->all(), [
            'farmers' => 'required|array',
            'farmers.*.identifier' => 'required|string',
            'farmers.*.lastname' => 'required|string',
            'farmers.*.firstname' => 'required|string',
            'farmers.*.phone' => 'required|string|min:10|max:10',
            'farmers.*.other_phone' => 'nullable|string|min:10|max:10',
            'farmers.*.residence' => 'required|string',
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::where('id', $request->input('user_id'))
            ->with('agribusiness')
            ->first();
        //dd($user->agribusiness_id, $user->departement, $user->agribusiness->delegation_id);
        if (!$user->agribusiness_id || !$user->departement || !$user->agribusiness->delegation_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'User missing required information'
            ], 400);
        }

        //dd($request->input('farmers'), $user);

        FarmerSyncJob::dispatch($request->input('farmers'), $user);

        return response()->json([
            'status' => 'queued',
            'message' => 'Synchronisation en arrière-plan. Les données seront traitées très bientôt.'
        ]);
    }
}
