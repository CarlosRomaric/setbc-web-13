<?php

namespace App\Http\Controllers\API;

use App\Actions\BuildFarmerPhonesZip;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Numéros de téléphone des producteurs, pour la synchronisation des TPE.
 *
 * GET /api/v1/farmers/phones/archive — un fichier zip que le TPE télécharge
 * puis décompresse : il y trouve « farmer-phones.json », un tableau JSON de
 * numéros (contenu détaillé dans App\Actions\BuildFarmerPhonesZip).
 *
 * PÉRIMÈTRE — TOUS les producteurs de la plateforme, quelle que soit la
 * délégation régionale ou le département (décision métier du 2026-11-10).
 * ⚠️ Contrairement à GET /api/v1/farmers, aucun filtre de périmètre : tout
 * jeton API valide donne accès à l'ensemble des numéros. Seules l'authentification
 * et la limite de débit protègent cette liste.
 */
class FarmerPhoneController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Le fichier est préparé à l'avance par la commande « zip:farmer-phones »
     * (toutes les heures) : cette méthode ne touche pas la base, elle sert le
     * fichier. L'en-tête Last-Modified indique au TPE de quand date la liste.
     */
    public function archive(): Response
    {
        $disk = Storage::disk('local');

        if (!$disk->exists(BuildFarmerPhonesZip::ZIP_PATH)) {
            // Le zip n'a pas encore été généré sur ce serveur (ex. juste après
            // un déploiement) : « php artisan zip:farmer-phones » le crée.
            return response()->json([
                'success' => false,
                'message' => 'Farmer phones file not generated yet.',
            ], 404);
        }

        return response()->download(
            $disk->path(BuildFarmerPhonesZip::ZIP_PATH),
            'farmer-phones.zip',
            ['Content-Type' => 'application/zip']
        );
    }
}
