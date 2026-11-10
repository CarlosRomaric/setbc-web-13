<?php

namespace App\Http\Controllers\API;

use App\Actions\BuildFarmerPhonesZip;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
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
     * fichier le plus récent.
     *
     * ÉVITER LES TÉLÉCHARGEMENTS INUTILES — la réponse porte l'en-tête
     * Last-Modified (date de génération du fichier). Si le TPE renvoie cette date
     * dans l'en-tête If-Modified-Since et qu'aucun fichier plus récent n'existe,
     * l'API répond « 304 Not Modified » sans contenu : le TPE garde sa liste et
     * n'a pas retéléchargé les ~650 Ko pour rien.
     */
    public function archive(Request $request): Response
    {
        $path = BuildFarmerPhonesZip::latestPath();

        if ($path === null) {
            // Aucun zip encore généré sur ce serveur (ex. juste après un
            // déploiement) : « php artisan zip:farmer-phones » le crée.
            return response()->json([
                'success' => false,
                'message' => "La liste des numéros n'est pas encore disponible. Réessayez plus tard.",
            ], 404, [], JSON_UNESCAPED_UNICODE); // accents lisibles tels quels
        }

        $response = response()->download(
            Storage::disk('local')->path($path),
            'farmer-phones.zip',
            ['Content-Type' => 'application/zip']
        );

        // isNotModified() compare If-Modified-Since à Last-Modified ; s'ils
        // concordent, il passe la réponse en 304 et la vide de son contenu.
        $response->isNotModified($request);

        return $response;
    }
}
