<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Year;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class YearController extends Controller
{

    /**
     * YearController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request)
    {
    	$years = Year::with('speculation')->where('state', 1)->get();
    
        return response()->json([
            'success' => true,
        	'data' => $years,
            'message' => 'Liste des campagnes.',
        	'meta' => []
        ], 200);
    }
}
