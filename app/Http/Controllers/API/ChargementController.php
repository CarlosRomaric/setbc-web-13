<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\ChargementCreateRequest;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use App\Models\VerifiedPurchase;
use Illuminate\Database\Eloquent\Builder;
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
        $data = Chargement::with('speculation', 'storages', 'chargementItems')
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
            $items = $request->get('items');

            $totalWeight = array_reduce($items, fn ($total, $item) => $total + $item['weight'], 0);
            $chargement = Chargement::find($items[0]['chargement_id']);

            if ($chargement->quantity < $totalWeight) {
                return response()->json([
                    'success' => false,
                    'message' => 'Le poids total du chargement effectué est supérieur au poids initial demandé.',
                ], 400);
            }

            $success = 0;
            foreach ($items as $item) {

                $item = (object) $item;

                $code = $item->code;

                $sealed = Sealed::query()
                    ->where('code', '=', $item->code)
                    ->first();

                $verifiedPurchase = VerifiedPurchase::with('items')
                    ->whereHas('items', function (Builder $builder) use ($code) {
                        $builder->where('code', '=', $code);
                    })
                    ->first();

                if (!is_null($verifiedPurchase) && !empty($verifiedPurchase)) {
                    if ($verifiedPurchase->storage_id == $item->storage_id) {
                        $isCreated = ChargementItem::updateOrCreate([
                            'chargement_id' => $item->chargement_id,
                            'storage_id' => $item->storage_id,
                            'sealed_id' => $sealed->id,
                        ], [
                            'user_id' => $request->user()->id,
                            'weight' => $item->weight,
                        ]);

                        if ($isCreated) {
                            $success++;
                        }
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Les données ont bien été enregistrées.',
                'data' => [
                    'success' => $success,
                    'total' => count($items)
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

}
