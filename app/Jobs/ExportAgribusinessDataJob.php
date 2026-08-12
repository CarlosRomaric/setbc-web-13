<?php

namespace App\Jobs;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\User;
use App\Services\Agribusiness\AgribusinessExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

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

    public $startDate;

    public $endDate;

    public function __construct($queryAgribusiness, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryAgribusiness = $queryAgribusiness;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryAgribusiness['userId'] ?? null;
    }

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

        $filePath = Excel::raw(new ExportExcel($service->rows()), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SNT | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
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

        return new AgribusinessExportService(
            $user,
            $this->queryAgribusiness['speculation_id'] ?? null,
            $this->queryAgribusiness['year_id'] ?? null,
            $this->startDate,
            $this->endDate
        );
    }
}
