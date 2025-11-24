<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Departement;
use App\Models\Lot;
use App\Models\Sealed;
use Log;
use App\Models\Delegation;


class SealedArchiveController extends Controller
{

    /**
     * SealedController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $fileName = $request->user()->departement;

        $filePath = storage_path("app/zip-files/sealeds/$fileName.zip");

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

    public function series(Request $request)
    {


        $fileName = $request->user()->departement;
        $departement=Departement::where('name',$fileName)->get()->first();
        $delegation_id = $departement->delegation_id;
        $delegation = Delegation::where('identifier',$delegation_id)->get()->first();
	$delegation = $delegation->delegation_name;
        $filePath = storage_path("app/zip-files/sealeds/series/$delegation.zip");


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

    public function infos(Request $request)
    {
        $duekoueAgribusinesses = [
            'A01100308', 'A01101208', 'A01101303', 'A01101308',
            'SC080019', 'SC080107', 'SC080243', 'SC080282', 'SC080407', 'SC080653',
            'SC080668', 'SC080671', 'SC080706', 'SC080762', 'SC080778', 'SC080798',
            'SC080847', 'SC080861', 'SC080872', 'SC080899', 'SC080943', 'SC080993',
            'SC080995', 'SC080998', 'SC081011', 'SC081021', 'SC081022', 'SC081036',
            'SC081095', 'SC081109', 'SC081207', 'SC081220', 'SC081222', 'SC081396',
            'SC081417', 'SC081427', 'SC081428', 'SC081430', 'SC081464', 'SC081506',
            'SC081530', 'SC081539', 'SC081557', 'SC081665', 'SC081669', 'SC081682',
            'SC081718', 'SC081723', 'SC081862', 'SC081882', 'SC081885', 'SC081929',
            'SC081947', 'SC081953', 'SC082124', 'SC082125', 'SC082126', 'SC082141',
            'SC082142', 'SC082143', 'SC082150', 'SC082350', 'SC082353', 'SC082359'
        ];

        $agbovilleAgribusinesses = [
            'SC040018', 'SC040083', 'SC040184', 'SC040067', 'SC040242',
            'SC040321', 'SC040015', 'SC040311', 'SC040216', 'SC040023',
            'SC040177', 'SC040047', 'SC040181', 'SC040157', 'SC040318',
            'SC040187', 'SC040163', 'SC040269', 'SC040063'
        ];

        $soubreAgribusinesses = [
            'SC120089', 'SC120095','SC120104'
        ];

        $agribusinessReference = auth()->user()->agribusiness->reference;

        if (in_array($agribusinessReference, $duekoueAgribusinesses)) {
            $base = '082425';
        } elseif (in_array($agribusinessReference, $agbovilleAgribusinesses)) {
            $base = '042425';
        } elseif (in_array($agribusinessReference, $soubreAgribusinesses)) {
            $base = '122425';
        } else {
            $departement = $request->user()->departement;
            $departement = Departement::where('name', $departement)->first();
            $delegation_id = $departement->delegation_id;
            $delegation = Delegation::where('identifier', $delegation_id)->first();
            $base = $delegation->identifier . "2324";
        }

        return response()->json([
            'status' => 200,
            'base' => $base
        ]);
    }


    public function getSealed($departement)
    {
        $sealeds = [];

        $lots = [
            'ABENGOUROU'=>[],
            'ABIDJAN'=>[
                'e7bfd3ef-1a49-4f5d-93a5-a09460e99a4e',
                'f0dbb9dc-e9bf-41ad-8926-6a45829f69e0'
            ],
            'ABOISSO'=>[],
            'AGBOVILLE'=>[],
            'BONGOUANOU'=>[],
            'DALOA'=>[],
            'DIVO'=>[],
            'DUEKOUE'=>[],
            'GAGNOA'=>[],
            'MAN'=>[],
            'SAN-PEDRO'=>[],
            'SOUBRE'=>[],
            'YAMOUSSOUKRO'=>[]
        ];

        $sealeds = Sealed::whereIn("lot_id",$lots[$departement])->orderBy('code','asc')->get()->toArray();
        $groups = array_chunk($sealeds, 64);
        $encodedGroups = [];
        foreach ($groups as $group) {
            $binaryString = '';
            foreach ($group as $sealed) {
                // Assuming 'USED' is represented by 1 and 'NO USED' is represented by 0

                $binaryString .= ($sealed['statut'] === 'USED') ? '1' : '0';
            }
            $binaryString = strrev($binaryString);
            $value = bindec($binaryString);
            $value = dechex((int)$value);
            $encodedGroups[]=$value;

        }
        return $encodedGroups;
    }

}
