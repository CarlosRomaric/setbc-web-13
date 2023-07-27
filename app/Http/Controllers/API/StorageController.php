<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class StorageController extends Controller
{

    /**
     * StorageController constructor.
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
        $data = Storage::query()
            ->setVisible(['cafe_stock', 'cacao_stock'])
            ->where(
                $request->user()->isPisteur() ? 'buyer_id' : 'agribusiness_id',
                '=',
                $request->user()->isPisteur() ? $request->user()->buyer_id : $request->user()->agribusiness_id
            )->get()->makeVisible(['cacao_stock','cafe_stock']);

        return response()->json([
            'success' => true,
            'message' => 'Storages list returned successfully.',
            'data' => $data
        ]);
    }

}
