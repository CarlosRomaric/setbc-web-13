<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Departement;
use App\Models\Lot;
use App\Models\Sealed;
use Log;
use App\Models\Delegation;
use App\Models\AgribusinessDelegationMapping;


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


        $agribusiness = auth()->user()->agribusiness;
        $agribusinessReference = $agribusiness->reference;

        // Check if agribusiness exists in mapping table
        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $agribusinessReference)->first();

        Log::info("Agribusiness Reference: " . $agribusinessReference);
        Log::info("Mapping Found: " . ($mapping ? 'Yes' : 'No'));


        if ($mapping) {
            $fileName = $request->user()->departement;
            $filePath = storage_path("app/zip-files/sealeds/series/zeros.zip");

        } else {

            $fileName = $request->user()->departement;
            $departement=Departement::where('name',$fileName)->get()->first();
            $delegation_id = $departement->delegation_id;
            $delegation = Delegation::where('identifier',$delegation_id)->get()->first();
            $delegation = $delegation->delegation_name;
            $filePath = storage_path("app/zip-files/sealeds/series/$delegation.zip");

        }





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
        $agribusiness = auth()->user()->agribusiness;
        $agribusinessReference = $agribusiness->reference;

        // Check if agribusiness exists in mapping table
        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $agribusinessReference)->first();

        if ($mapping) {
            // Get the delegation identifier from the agribusiness relationship
            $delegation = $agribusiness->delegation;
            $base = $delegation->identifier . "2425";
        } else {
            // If not in mapping, use old logic with 2324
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
