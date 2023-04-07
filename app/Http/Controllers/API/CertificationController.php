<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Certification;
use Illuminate\Http\JsonResponse;


class CertificationController extends Controller
{

    /**
     * CertificationController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @return JsonResponse
     */
    public function index()
    {
        $data = Certification::query()
        			->orderBy('name')
        			->get();

        return response()->json([
            'success' => true,
            'message' => 'Certifications list returned successfully.',
            'data' => $data
        ]);
    }
}
