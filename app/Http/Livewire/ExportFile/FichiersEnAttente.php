<?php

namespace App\Http\Livewire\ExportFile;

use App\Models\ExportFile;
use Livewire\Component;

/**
 * ============================================================================
 *  « VOTRE FICHIER EST PRÊT » — LE CANAL QUI NE DÉPEND PAS DU MAIL
 * ============================================================================
 *
 * Un bandeau en haut de chaque page : les exports du compte connecté que le
 * mail n'a pas pu livrer, avec un bouton de téléchargement.
 *
 * ⚠️ POURQUOI DANS LA PAGE, ET PAS (SEULEMENT) PAR MAIL. Quand un export finit
 * ici, c'est que le serveur de mail a refusé quatre envois sur 42 minutes. Le
 * mail qui annonce le lien peut se perdre de la même façon ; la page, elle, sera
 * vue à la prochaine connexion.
 *
 * Un fichier disparaît du bandeau une fois téléchargé, ou à son expiration.
 * Aucune propriété publique ne porte d'identifiant : la liste est recalculée
 * côté serveur pour le compte connecté, le navigateur ne choisit rien.
 */
class FichiersEnAttente extends Component
{
    public function render()
    {
        $fichiers = auth()->check()
            ? ExportFile::query()
                ->disponibles()
                ->where('user_id', auth()->id())
                ->whereNull('downloaded_at')
                ->orderByDesc('created_at')
                ->get()
            : collect();

        return view('livewire.export-file.fichiers-en-attente', ['fichiers' => $fichiers]);
    }
}
