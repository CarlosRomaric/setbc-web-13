<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;

class FarmerHashController extends Controller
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
        $redis = Redis::connection();

        return response()->json([
            'success' => true,
            'message' => 'Farmer hash returned',
            'hash' => $redis->get("FARMER_HASH_{$request->user()->departement}")
        ]);
    }

}
