<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\SealedResource;
use App\Models\Sealed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;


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
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        $sealeds = Sealed::query()
        			->whereHas('lot.departement', function($query) use($request) {
                    	$query->where('name', '=', $request->user()->departement);
                    })
        			->paginate($request->get('perPage', 100));

        return SealedResource::collection($sealeds)
            ->additional([
                'success' => true,
                'message' => 'Returned sealeds list.'
            ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function used(Request $request)
    {
        $sealed = Sealed::where('statut', 'USED')
        	->filterByDate($request->only('date'))
        	->get();

        return SealedResource::collection($sealed)
            ->additional([
                'success' => true,
                'message' => 'Returned used sealed list.'
            ]);
    }
}
