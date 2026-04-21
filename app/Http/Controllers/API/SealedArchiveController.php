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

        // Récupérer la base spécifiée (pour nouvelle version)
        $base = $request->query('base');
        $appVersion = $request->header('version-app', '');
        $isOldVersion = $this->isVersionOld($appVersion);

        // Vérifier si l'agribusiness existe dans la table de mapping
        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $agribusinessReference)->first();

        Log::info("Agribusiness Reference: " . $agribusinessReference);
        Log::info("Mapping Found: " . ($mapping ? 'Yes' : 'No'));
        Log::info("Base requested: " . ($base ?? 'none'));
        Log::info("App Version: " . $appVersion);
        Log::info("Is Old Version: " . ($isOldVersion ? 'Yes' : 'No'));

        // Déterminer le nom du fichier ZIP à utiliser
        $zipFilename = null;

        if ($mapping) {
            // Cas mapping : utiliser la base spécifiée ou la nouvelle par défaut
            if (!$isOldVersion && $base) {
                // Nouvelle version avec base spécifique
                $zipFilename = $base . '.zip';
            } elseif (!$isOldVersion) {
                // Nouvelle version sans base spécifiée → utiliser la nouvelle base (2425)
                $delegation = $agribusiness->delegation;
                $zipFilename = $delegation->identifier . "2425.zip";
            } else {
                // Ancienne version → comportement original (zeros.zip)
                $zipFilename = 'zeros.zip';
            }

            $filePath = storage_path("app/zip-files/sealeds/series/" . $zipFilename);

        } else {
            // Cas non-mapping : comportement basé sur la délégation
            $fileName = $request->user()->departement;
            $departement = Departement::where('name', $fileName)->get()->first();
            $delegation_id = $departement->delegation_id;
            $delegation = Delegation::where('identifier', $delegation_id)->get()->first();
            $delegationName = $delegation->delegation_name;

            if (!$isOldVersion && $base) {
                // Nouvelle version avec base spécifique
                $zipFilename = $base . '.zip';
            } elseif (!$isOldVersion) {
                // Nouvelle version sans base spécifiée → utiliser la nouvelle base (2425)
                $zipFilename = $delegation->identifier . "2425.zip";
            } else {
                // Ancienne version → utiliser le nom de délégation
                $zipFilename = $delegationName . '.zip';
            }

            $filePath = storage_path("app/zip-files/sealeds/series/" . $zipFilename);
        }

        Log::info("Looking for file: " . $filePath);

        // Déterminer le nom du fichier téléchargé (pour l'affichage)
        $downloadName = $request->user()->departement . '_' . ($base ?? 'default') . '.zip';

        if (file_exists($filePath)) {
            return response()->download($filePath, $downloadName, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment'
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => "File not found: {$zipFilename}. Please ensure ZIP files are generated for bases: 062324 and 062425."
        ], 400);
    }

  public function infos(Request $request)
   {
        $agribusiness = auth()->user()->agribusiness;
        $agribusinessReference = $agribusiness->reference;

        // Récupérer la version de l'app depuis les headers
        $appVersion = $request->header('version-app', '');

        // Check if agribusiness exists in mapping table
        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $agribusinessReference)->first();

        if ($mapping) {
            // Get the delegation identifier from the agribusiness relationship
            $delegation = $agribusiness->delegation;
            $baseOld = $delegation->identifier . "2324";  // Campagne 2023-2024
            $baseNew = $delegation->identifier . "2425";  // Campagne 2024-2025
        } else {
            // If not in mapping, use old logic
            $departement = $request->user()->departement;
            $departement = Departement::where('name', $departement)->first();
            $delegation_id = $departement->delegation_id;
            $delegation = Delegation::where('identifier', $delegation_id)->first();
            $baseOld = $delegation->identifier . "2324";  // Campagne 2023-2024
            $baseNew = $delegation->identifier . "2425";  // Campagne 2024-2025
        }

        // Fonction pour comparer les versions
        $isOldVersion = $this->isVersionOld($appVersion);

        if ($isOldVersion) {
            // Ancienne version : retourne uniquement la campagne 2023-2024
            return response()->json([
                'status' => 200,
                'base' => $baseOld
            ]);
        } else {
            // Nouvelle version : retourne les deux campagnes
            return response()->json([
                'status' => 200,
                'base' => [$baseOld, $baseNew]
            ]);
        }
    }

/**
 * Détermine si la version est une ancienne version (avant 1.27.0)
 */
private function isVersionOld($versionString)
{
    // Extraire le numéro de version (ex: "V 1.26.1 PROD" -> "1.26.1")
    preg_match('/(\d+\.\d+\.\d+)/', $versionString, $matches);

    if (empty($matches)) {
        // Si on ne peut pas extraire la version, on considère que c'est une nouvelle version
        return false;
    }

    $version = $matches[1];

    // Comparer les versions (1.26.x et inférieur sont considérées comme anciennes)
    return version_compare($version, '1.27.0', '<');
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
