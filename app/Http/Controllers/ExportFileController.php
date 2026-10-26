<?php

namespace App\Http\Controllers;

use App\Models\ExportFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * ============================================================================
 *  TÉLÉCHARGER UN FICHIER D'EXPORT QUE LE MAIL N'A PAS PU LIVRER
 * ============================================================================
 *
 * Voir la migration create_export_files_table pour le pourquoi.
 *
 * 🔐 TROIS VERROUS, DANS CET ORDRE :
 *
 *   1. la route est derrière « auth » : il faut être connecté ;
 *   2. le navigateur désigne une LIGNE de export_files, jamais un chemin de
 *      fichier — impossible de demander « ../../.env » ;
 *   3. cette ligne doit appartenir au compte connecté. Sinon : 404, et non
 *      403, pour ne pas confirmer à un curieux qu'un fichier existe sous cet
 *      identifiant.
 */
class ExportFileController extends Controller
{
    public function download(ExportFile $exportFile)
    {
        abort_unless($this->estLeProprietaire($exportFile), 404);

        // Expiré ou déjà effacé par la purge : on le dit clairement, plutôt
        // qu'une erreur serveur incompréhensible.
        abort_unless($exportFile->estDisponible(), 410, 'Ce fichier a expiré. Relancez l\'export.');

        // Noté, pour que le bandeau cesse de le proposer. Le fichier reste
        // téléchargeable jusqu'à expiration : un téléchargement interrompu se
        // relance.
        if ($exportFile->downloaded_at === null) {
            $exportFile->update(['downloaded_at' => now()]);
        }

        return Storage::disk('local')->download($exportFile->path, $exportFile->filename);
    }

    /**
     * Le fichier appartient-il au compte connecté ?
     *
     * ⚠️ NI « === » TEL QUEL, NI SENSIBLE À LA CASSE. Deux pièges de SQL Server,
     * invisibles sous MySQL en local :
     *   - un identifiant peut revenir en MAJUSCULES (colonne uniqueidentifier) ;
     *   - une colonne nchar peut revenir complétée par des espaces.
     * Une égalité stricte refusait alors au propriétaire son propre fichier.
     * Un identifiant vide n'appartient à personne : il ne doit jamais
     * « correspondre » à un compte sans identifiant.
     */
    private function estLeProprietaire(ExportFile $exportFile): bool
    {
        $proprietaire = trim((string) $exportFile->user_id);
        $connecte = trim((string) Auth::id());

        return $proprietaire !== '' && strcasecmp($proprietaire, $connecte) === 0;
    }
}
