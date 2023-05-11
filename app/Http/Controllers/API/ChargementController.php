<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\ChargementCreateRequest;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class ChargementController extends Controller
{

    /**
     * ChargementController constructor.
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
        $data = Chargement::with('speculation', 'storages')
                    ->whereHas('storages', function ($query) use ($request) {
                        $query->where('id', '=', $request->storage_id);
                    })->get();

        return response()->json([
            'success' => true,
            'message' => 'Chargement list returned successfully.',
            'data' => $data
        ]);
    }

    /**
     * @param ChargementCreateRequest $request
     * @return JsonResponse
     */
    public function store(ChargementCreateRequest $request)
    {
        try {

            foreach ($request->get('items') as $item) {

                $item = (object) $item;
                $sealed = Sealed::where('code', '=', $item->code)->first();
                ChargementItem::create([
                    'chargement_id' => $item->chargement_id,
                    'storage_id' => $item->storage_id,
                    'user_id' => $request->user()->id,
                    'sealed_id' => $sealed->id,
                    'weight' => $item->weight,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Les données ont bien été enregistrées.',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

}
