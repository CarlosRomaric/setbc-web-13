<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Agribusiness\AgribusinessExportService;
use App\Support\CampagnePeriode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  L'EXTRACTION EXCEL DES COOPÉRATIVES, ENVOYÉE PAR MAIL
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE CONTIENT PLUS DE RÈGLE MÉTIER.** Il enchaîne trois gestes :
 * retrouver l'utilisateur, demander les lignes au service, fabriquer le classeur
 * et l'envoyer.
 *
 * Le « qui exporte quoi » et le « d'où viennent les chiffres » vivent dans
 * App\Services\Agribusiness\AgribusinessExportService. C'est là-bas qu'il faut
 * les lire et les modifier.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI LE CONTEXTE EST TRANSPORTÉ DANS LA CHARGE DU JOB
 * ----------------------------------------------------------------------------
 *
 * Un job de queue s'exécute **plus tard, dans un autre processus** : il n'a NI
 * session NI utilisateur connecté. Un « session('speculation_id') » y renvoie
 * silencieusement null.
 *
 * C'est précisément ce qui clochait : le calcul de la quantité achetée lisait la
 * session, ne trouvait rien, et retombait toujours sur le Cacao. Un utilisateur
 * qui avait choisi Café — ou « toutes spéculations » — recevait donc un fichier
 * qui ne correspondait pas à son écran, sans le moindre avertissement.
 *
 * La spéculation et la campagne voyagent désormais AVEC le job, déposées par la
 * fenêtre d'export qui, elle, s'exécute bien dans la session de l'utilisateur.
 * C'est le même procédé que ExportActiveAgribusinessDataJob, juste à côté.
 */
class ExportAgribusinessDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Le contexte déposé par la fenêtre d'export. Clés attendues :
     * « userId », « user_type », « speculation_id », « year_id ».
     */
    public $queryAgribusiness;

    public $email;

    public $filename;

    public $userId;

    /**
     * ⚠️ LA SIGNATURE A PERDU SES DEUX DATES, ET C'EST VOULU.
     *
     * Elles venaient de la fenêtre d'export et portaient sur la date de CRÉATION
     * des coopératives, quand l'écran filtre désormais sur leur ACTIVITÉ. Deux
     * sens différents pour un même mot, c'est un fichier qui ne correspond pas à
     * ce que l'utilisateur regardait.
     *
     * La campagne, la période et les critères voyagent maintenant DANS
     * « $queryAgribusiness », sous des clés nommées : un paramètre mal placé n'y
     * passe plus inaperçu.
     */
    public function __construct($queryAgribusiness, $email, $filename)
    {
        $this->queryAgribusiness = $queryAgribusiness;
        $this->email = $email;
        $this->filename = $filename;
        $this->userId = $queryAgribusiness['userId'] ?? null;
    }

    /**
     * ============================================================================
     *  ⚠️ LE FICHIER EST ÉCRIT SUR DISQUE, PAS CONSTRUIT EN MÉMOIRE
     * ============================================================================
     *
     * L'ancienne version faisait « Excel::raw(...) », qui fabrique le classeur
     * entier en mémoire PUIS le rend sous forme de chaîne. Mesuré sur un worker
     * limité à 128 Mo (config/horizon.php) :
     *
     *      5 000 coopératives -> 110 Mo     7 000 -> 124 Mo     8 000 -> ✗ crash
     *
     * Le fichier est désormais écrit paquet par paquet par Laravel Excel (voir
     * App\Exports\AgribusinessExport), puis joint au mail DEPUIS LE DISQUE. Le pic
     * mémoire ne dépend plus du nombre de coopératives.
     *
     * ⚠️ Le fichier temporaire est supprimé dans un « finally » : si l'envoi du
     * mail échoue, le job repart en file d'attente (tries = 3) et écrirait un
     * nouveau fichier à chaque tentative. Sans ce nettoyage, storage/app/exports
     * se remplit en silence jusqu'à saturer le disque du serveur.
     */
    public function handle()
    {
        $service = $this->service();

        // ⚠️ Sans utilisateur, on n'envoie RIEN. L'ancienne version faisait
        // « User::find(...)->type » sans vérifier : sur un compte supprimé entre
        // la demande et l'exécution, le job échouait sur un « property on null »
        // et repartait en file d'attente à chaque tentative.
        if ($service === null) {
            return;
        }

        // Un nom unique par tentative : deux exports lancés en même temps ne
        // doivent pas s'écraser l'un l'autre.
        $chemin = 'exports/' . $this->filename . '-' . Str::random(8) . '.xlsx';

        // Le dossier doit exister avant que ZipArchive n'écrive dedans : il
        // n'est pas versionné, et storage/ est vide sur un serveur fraîchement
        // déployé.
        Storage::disk('local')->makeDirectory('exports');

        $service->ecrireClasseur(Storage::disk('local')->path($chemin));

        $cheminComplet = Storage::disk('local')->path($chemin);

        try {
            Mail::send([], [], function ($message) use ($cheminComplet) {
                $message->to([$this->email])
                    ->subject('SNT | Extraction en excel')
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
     * Les coopératives que ce job exporterait.
     *
     * Conservée publique : c'est par elle qu'on vérifie le cloisonnement sans
     * exécuter handle(), qui fabrique un fichier et ENVOIE UN MAIL. Voir
     * AgribusinessExportScopeTest.
     */
    public function query(): Builder
    {
        $service = $this->service();

        if ($service === null) {
            // Pas d'utilisateur, donc aucun périmètre : on ferme. Jamais « tout »
            // par défaut — un cloisonnement qui échoue doit fermer, pas ouvrir.
            return \App\Models\Agribusiness::query()->whereRaw('1 = 0');
        }

        return $service->query();
    }

    /** Le service, ou null si l'utilisateur d'origine n'existe plus. */
    private function service(): ?AgribusinessExportService
    {
        $user = User::find($this->userId);

        if ($user === null) {
            return null;
        }

        $campagne = $this->queryAgribusiness['campagne_activite'] ?? null;

        // ⚠️ Pas de campagne = pas de bornage d'activité, et surtout PAS un repli
        // silencieux sur la campagne en cours : le fichier doit refléter l'écran.
        $periode = $campagne
            ? CampagnePeriode::pour(
                $campagne,
                $this->queryAgribusiness['debut_activite'] ?? null,
                $this->queryAgribusiness['fin_activite'] ?? null
            )
            : null;

        return new AgribusinessExportService(
            $user,
            $this->queryAgribusiness['speculation_id'] ?? null,
            $this->queryAgribusiness['year_id'] ?? null,
            $periode,
            (array) ($this->queryAgribusiness['criteres'] ?? [])
        );
    }
}
