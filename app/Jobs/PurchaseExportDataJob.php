<?php

namespace App\Jobs;

use App\Services\Purchase\PurchaseExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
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
     * « purchase_type », « search », « advanced_filters ».
     * Voir PurchaseTable::exportSelected(), qui les rassemble.
     */
    public $queryPurchase;

    public $email;

    public $filename;

    public $startDate;

    public $endDate;

    /**
     * ⚠️ UNE SEULE TENTATIVE, ET C'EST DÉLIBÉRÉ.
     *
     * La file commune rejoue trois fois. Pour une extraction, c'est le pire des
     * réglages : un traitement déterministe qui a manqué de TEMPS ne se passera
     * pas mieux à l'identique la fois suivante. On brûlait donc trois fois la
     * durée du timeout, et l'utilisateur ne recevait ni fichier ni explication.
     *
     * On échoue une bonne fois, et failed() prévient le demandeur.
     */
    public $tries = 1;

    /**
     * Le temps accordé à l'écriture du fichier.
     *
     * ⚠️ Doit rester INFÉRIEUR au « retry_after » de la connexion redis
     * (config/queue.php : 1250 s). Sinon la file redonnerait le job à un second
     * worker pendant que le premier travaille encore, et le demandeur recevrait
     * deux fichiers identiques.
     */
    public $timeout = 600;

    public function __construct($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPurchase = $queryPurchase;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;

        /**
         * ⚠️ FILE DÉDIÉE : une extraction ne doit pas retarder les SMS.
         *
         * Elle parcourt des dizaines de milliers d'achats et occuperait sinon,
         * pendant tout ce temps, l'un des cinq processus partagés par les mails,
         * les SMS et les synchronisations — qui, eux, doivent partir tout de
         * suite. Voir le superviseur « supervisor-exports » dans
         * config/horizon.php.
         */
        $this->onQueue('exports');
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
     * ⚠️ PRÉVENIR PLUTÔT QUE DE LAISSER ATTENDRE.
     *
     * Appelée par Laravel quand le job échoue définitivement — dépassement du
     * temps imparti, base injoignable, serveur de mail en panne.
     *
     * Sans elle, l'échec est parfaitement SILENCIEUX du point de vue de
     * l'utilisateur : il a vu « votre fichier est en cours de préparation », et
     * puis plus rien. Au bout de quelques heures il relance la demande, ce qui
     * échoue pareillement et charge le serveur davantage.
     *
     * ⚠️ L'envoi est lui-même enveloppé : si c'est le mail qui est en panne, cette
     * méthode échouerait à son tour et masquerait la cause d'origine dans les
     * journaux.
     */
    public function failed(\Throwable $erreur): void
    {
        Log::error("Extraction des achats en échec pour {$this->email}", [
            'fichier' => $this->filename,
            'periode' => [$this->startDate, $this->endDate],
            'erreur' => $erreur->getMessage(),
        ]);

        try {
            Mail::raw(
                "Bonjour,\n\n"
                    . "Votre extraction « {$this->filename} » n'a pas pu être générée.\n\n"
                    . "La sélection demandée est probablement trop volumineuse. "
                    . "Réessayez sur une période plus courte, ou en choisissant une coopérative.\n\n"
                    . "SETBC",
                function ($message) {
                    $message->to($this->email)->subject("SETBC | Votre extraction n'a pas abouti");
                }
            );
        } catch (\Throwable $envoiEnEchec) {
            Log::error("Impossible de prévenir {$this->email} de l'échec de son extraction", [
                'erreur' => $envoiEnEchec->getMessage(),
            ]);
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
