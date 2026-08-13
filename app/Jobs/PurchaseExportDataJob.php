<?php

namespace App\Jobs;

use App\Services\Purchase\PurchaseExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  L'EXTRACTION EXCEL DE L'HISTORIQUE DES ACHATS, ENVOYÉE PAR MAIL
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE CONTIENT PLUS DE RÈGLE MÉTIER.** Il enchaîne trois gestes :
 * écrire le classeur, l'envoyer, effacer le fichier temporaire.
 *
 * Le « qui exporte quoi » et le « que contient chaque ligne » vivent dans
 * App\Services\Purchase\PurchaseExportService. C'est là-bas qu'il faut les lire
 * et les modifier.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI LE CONTEXTE VOYAGE DANS LA CHARGE DU JOB
 * ----------------------------------------------------------------------------
 *
 * Un job de queue s'exécute **plus tard, dans un autre processus** : il n'a NI
 * session NI utilisateur connecté. Un « session('agribusiness_id') » y renvoie
 * silencieusement null.
 *
 * C'est précisément ce qui clochait. L'ancien service calculait son périmètre en
 * lisant la session ; il n'y trouvait rien, la liste d'identifiants ressortait
 * vide, et le filtre était alors ABANDONNÉ plutôt qu'appliqué. Le fichier envoyé
 * contenait donc plus de lignes que son destinataire n'en voit à l'écran — sans
 * erreur, sans trace.
 *
 * Tout ce dont dépend le périmètre est désormais déposé par la fenêtre d'export,
 * qui, elle, s'exécute bien dans la session de l'utilisateur.
 */
class PurchaseExportDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Le contexte déposé par la fenêtre d'export.
     *
     * Clés attendues : « userId », « agribusiness_id », « speculation_id »,
     * « year_purchase_id », « purchase_type », « search », « advanced_filters ».
     * Voir PurchaseTable::exportSelected(), qui les rassemble.
     */
    public $queryPurchase;

    public $email;

    public $filename;

    public $startDate;

    public $endDate;

    public function __construct($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPurchase = $queryPurchase;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    /**
     * ============================================================================
     *  ⚠️ LE FICHIER EST ÉCRIT AU FIL DE L'EAU, PAS CONSTRUIT EN MÉMOIRE
     * ============================================================================
     *
     * L'ancienne version montait un objet Spreadsheet complet, cellule par
     * cellule, avant de l'enregistrer. Le découpage par paquets qui
     * l'accompagnait limitait les MODÈLES chargés, pas les CELLULES : la mémoire
     * croissait donc avec le nombre de lignes.
     *
     * Mesuré sur l'export des coopératives, avec la limite réelle du worker
     * (128 Mo, config/horizon.php) et SEPT colonnes :
     *
     *      5 000 lignes -> 110 Mo     7 000 -> 124 Mo     8 000 -> ✗ plantage
     *
     * Ce fichier-ci en compte SEIZE : son plafond était donc plus bas encore.
     * L'écriture en flux ramène l'empreinte à quelques mégaoctets, quel que soit
     * le volume.
     *
     * ⚠️ Le fichier temporaire est supprimé dans un « finally » : si l'envoi du
     * mail échoue, le job repart en file d'attente (tries = 3) et écrirait un
     * nouveau fichier à chaque tentative. Sans ce nettoyage, storage/app/exports
     * se remplit en silence jusqu'à saturer le disque du serveur.
     */
    public function handle()
    {
        // Un nom unique par tentative : deux exports lancés en même temps ne
        // doivent pas s'écraser l'un l'autre.
        $chemin = 'exports/' . $this->filename . '-' . Str::random(8) . '.xlsx';

        // Le dossier doit exister avant que ZipArchive n'écrive dedans : il n'est
        // pas versionné, et storage/ est vide sur un serveur fraîchement déployé.
        Storage::disk('local')->makeDirectory('exports');

        $cheminComplet = Storage::disk('local')->path($chemin);

        try {
            $this->service()->ecrireClasseur($cheminComplet);

            Mail::send([], [], function ($message) use ($cheminComplet) {
                $message->to([$this->email])
                    ->subject('SETBC | Extraction en excel')
                    ->attach($cheminComplet, [
                        'as' => $this->filename . '.xlsx',
                        'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ]);
            });
        } finally {
            Storage::disk('local')->delete($chemin);
        }
    }

    /**
     * Le service chargé du périmètre et des lignes.
     *
     * Conservée publique : c'est par elle qu'on vérifie le cloisonnement sans
     * exécuter handle(), qui fabrique un fichier et ENVOIE UN MAIL.
     */
    public function service(): PurchaseExportService
    {
        return new PurchaseExportService(array_merge(
            is_array($this->queryPurchase) ? $this->queryPurchase : [],
            [
                'start_date' => $this->startDate,
                'end_date' => $this->endDate,
            ]
        ));
    }
}
