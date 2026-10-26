<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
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
        $delegation = $this->resolveDelegation($request);

        if (!$delegation) {
            return response()->json([
                'status'  => 404,
                'message' => 'Délégation introuvable pour cet utilisateur.',
            ], 404);
        }

        // Préfixes de toutes les campagnes actives (config/campagnes.php),
        // de la plus ancienne à la plus récente (la dernière = campagne en cours).
        $bases = array_map(
            fn ($code) => $delegation->identifier . $code,
            config('campagnes.codes', [])
        );

        if (empty($bases)) {
            return response()->json([
                'status'  => 500,
                'message' => 'Aucune campagne active configurée.',
            ], 500);
        }

        // La forme de réponse dépend de la version de l'application :
        //  - ancienne app (< 1.27.0) : la campagne en cours, sous forme de chaîne ;
        //  - nouvelle app (>= 1.27.0) : toutes les campagnes actives, sous forme de tableau.
        $additionalFormats = [];
        $formats = app(SealedFormatPolicy::class)->allowedFormats($request->user()->agribusiness);
        if ($formats) {
            $patterns = array_column($formats, 'regex');
            $additionalFormats = [
                'regex' => count($patterns) === 1 ? $patterns[0] : '(?:' . implode(')|(?:', $patterns) . ')',
                'sealed_ranges' => array_merge([], ...array_column($formats, 'ranges')),
                'sealed_formats' => $formats,
            ];
        }

        if ($this->isVersionOld($request->header('version-app', ''))) {
            return response()->json([
                'status' => 200,
                'base'   => end($bases),
            ] + $additionalFormats);
        }

        return response()->json([
            'status' => 200,
            'base'   => array_values($bases),
        ] + $additionalFormats);
    }

    /**
     * Résout la délégation de l'utilisateur courant.
     *
     * Si la coopérative figure dans la table de mapping, la délégation est
     * prise via sa relation ; sinon elle est résolue via le département de
     * l'utilisateur. Retourne null si elle ne peut pas être déterminée.
     */
    private function resolveDelegation(Request $request): ?Delegation
    {
        $agribusiness = $request->user()->agribusiness;

        if (!$agribusiness) {
            return null;
        }

        // Coopérative présente dans la table de mapping → délégation via la relation.
        $mapping = AgribusinessDelegationMapping::where(
            'agribusiness_reference', $agribusiness->reference
        )->first();

        if ($mapping) {
            return $agribusiness->delegation;
        }

        // Sinon, résolution via le département de l'utilisateur.
        $departement = Departement::where('name', $request->user()->departement)->first();

        if (!$departement) {
            return null;
        }

        return Delegation::where('identifier', $departement->delegation_id)->first();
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

        $sealeds = Sealed::withoutAdditionalFormats()->whereIn("lot_id",$lots[$departement])->orderBy('code','asc')->get()->toArray();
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
