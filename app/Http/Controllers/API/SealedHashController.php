<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;

class SealedHashController extends Controller
{

    /**
     * SealedController constructor.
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
            'message' => 'Sealed hash returned',
            'hash' => $redis->get("SEALED_HASH_{$request->user()->departement}")
        ]);
    }

}
