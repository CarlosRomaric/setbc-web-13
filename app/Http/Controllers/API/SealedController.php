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
        $start = '';
        $end = '';

        switch(auth()->user()->agribusiness->reference) {
            case 'SC081022':
                $start = '08242500000001';
                $end = '08242500005000';
                break;
            
            case 'SC081396':
                $start = '08242500005001';
                $end = '08242500006600';
                break;

            case 'SC082142':
                $start = '08242500006601';
                $end = '08242500008700';
                break;

            case 'SC082353':
                $start = '08242500008701';
                $end = '08242500011700';
                break;
            
            default:
                $request->merge(['departement' => auth()->user()->departement->name]);
                break;
        }


        if($start != '' && $end != '') {
            $sealeds = Sealed::whereBetween('code', [$start, $end])
                ->paginate($request->get('perPage', 10000));
        } else
        {
            $sealeds = Sealed::query()
                ->whereHas('lot.departement', function($query) use($request) {
                    $query->where('name', '=', $request->user()->departement->name);
                })
                ->paginate($request->get('perPage', 100));
        }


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
