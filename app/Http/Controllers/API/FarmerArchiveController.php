<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class FarmerArchiveController extends Controller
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
        $fileName = $request->user()->departement;

        $filePath = storage_path("app/zip-files/farmers/$fileName.zip");

        if (file_exists($filePath)) {
            return response()->download($filePath, $fileName . '.zip', [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment'
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'File not found or is not a zip file.'
        ], 400);
    }

}
