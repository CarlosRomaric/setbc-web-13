<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ZipArchive;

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
        $farmers = Farmer::query()
            ->orderBy('lastname')
            ->orderBy('firstname')
            ->where(
                'departement', '=', $request->user()->departement
            )
            ->where(DB::raw("substring(phone,1, 2)"), '!=', '99')
            ->get();

        $zip = new ZipArchive;
        $zipFileName = 'farmers.zip';

        if ($zip->open($zipFileName, ZipArchive::CREATE) !== true) {
            return response()->json([
                'success' => false,
                'message' => 'Error to create farmers zip file'
            ], 500);
        }

        $zip->addFromString('farmers.json', json_encode($farmers));
        $zip->close();

        $headers = [
            'Content-Type' => 'application/zip',
            'Content-disposition' => 'attachment; filename='.$zipFileName,
            'Content-Length' => filesize($zipFileName),
        ];

        return response()->download(
            $zipFileName,
            $zipFileName,
            $headers
        )->deleteFileAfterSend();
    }

}
