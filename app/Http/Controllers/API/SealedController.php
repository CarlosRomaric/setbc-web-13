<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Sealed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;


class SealedController extends Controller
{

    /**
     * SealedController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

	/**
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $sealed = Sealed::query()
        			->whereHas('lot.departement', function($query) use($request) {
                    	$query->where('name', '=', $request->user()->departement);
                    })
        			->get();
    
        return response()->json([
            'success' => true,
        	'data' => $sealed,
            'message' => 'Returned sealed list.'
        ], 200);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function used(Request $request)
    {
        $sealed = Sealed::where('statut', 'USED')
        	->filterByDate($request->only('date'))
        	->get();
    
        return response()->json([
            'success' => true,
        	'data' => $sealed,
            'message' => 'Returned used sealed list.'
        ], 200);
    }
}
