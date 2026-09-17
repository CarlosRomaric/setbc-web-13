<?php

namespace App\Jobs;

use App\Models\Farmer;
use App\Models\User;
use App\Services\Farmer\FarmerExportService;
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
 *  L'EXTRACTION EXCEL DES PRODUCTEURS, ENVOYÉE PAR MAIL
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE CONTIENT PLUS DE RÈGLE MÉTIER.** Il enchaîne trois gestes :
 * retrouver l'utilisateur, demander le classeur au service, l'envoyer.
 *
 * Le « qui exporte quoi » et le « d'où viennent les chiffres » vivent dans
 * App\Services\Farmer\FarmerExportService, qui part de la MÊME requête que
 * l'écran (FarmerListService). C'est là-bas qu'il faut les lire et les modifier.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA SIGNATURE A CHANGÉ, ET C'ÉTAIT LE BUG
 * ----------------------------------------------------------------------------
 *
 * L'ancienne était `($userId, $email, $filenamePrefix, $batchSize)`, alors que la
 * fenêtre d'export appelait déjà `dispatch($userId, $email, $nom, $debut, $fin)`.
 * La date de début atterrissait donc dans la taille des lots — `chunk('2025-10-01')`,
 * lu comme 2025 — et la date de fin était **jetée en silence**, PHP acceptant les
 * arguments surnuméraires sans broncher.
 *
 * Conséquence : **le fichier contenait tous les producteurs du périmètre, quelles
 * que soient les dates saisies.** Aucune erreur, aucun avertissement.
 *
 * Le contexte voyage désormais dans UN tableau nommé. Un paramètre oublié ou mal
 * placé n'y passe plus inaperçu : il manque, et ça se voit.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI LE CONTEXTE EST TRANSPORTÉ DANS LA CHARGE DU JOB
 * ----------------------------------------------------------------------------
 *
 * Un job de queue s'exécute **plus tard, dans un autre processus** : il n'a NI
 * session NI utilisateur connecté, et un « session('year_id') » y renvoie
 * silencieusement null. Les filtres de l'écran ne peuvent être lus qu'au moment
 * où l'utilisateur clique — c'est-à-dire dans le composant Livewire.
 */
class ExportFarmerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Le contexte déposé par la fenêtre d'export. Clés attendues :
     * « year_id », « start_date », « end_date », « search », « advanced ».
     */
    public array $contexte;

    public $userId;

    public $email;

    public $filename;

    public function __construct($userId, $email, $filename, array $contexte = [])
    {
        $this->userId = $userId;
        $this->email = $email;
        $this->filename = $filename;
        $this->contexte = $contexte;
    }

    /**
     * ============================================================================
     *  ⚠️ LE FICHIER EST ÉCRIT SUR DISQUE, PAS CONSTRUIT EN MÉMOIRE
     * ============================================================================
     *
     * L'ancienne version faisait « Excel::raw(...) » par lots de 1 000 lignes,
     * ce qui fabrique le classeur entier en mémoire PUIS le rend sous forme de
     * chaîne — et obligeait à envoyer **un courriel par lot**. Un export de
     * 25 000 producteurs, c'était vingt-cinq messages portant chacun un fichier
     * partiel, à recoller à la main.
     *
     * Le classeur est désormais écrit ligne par ligne sur le disque (voir
     * FarmerExportService::ecrireClasseur), puis joint au mail DEPUIS LE DISQUE.
     * Le pic mémoire ne dépend plus du nombre de producteurs, et il n'y a qu'un
     * seul fichier — donc plus besoin de brider l'export à une semaine.
     *
     * ⚠️ Le fichier temporaire est supprimé dans un « finally » : si l'envoi du
     * mail échoue, le job repart en file d'attente et écrirait un nouveau fichier
     * à chaque tentative. Sans ce nettoyage, storage/app/exports se remplit en
     * silence jusqu'à saturer le disque du serveur.
     */
    public function handle()
    {
        $service = $this->service();

        // ⚠️ Sans utilisateur, on n'envoie RIEN. Sur un compte supprimé entre la
        // demande et l'exécution, un « User::find(...)->type » échouerait sur un
        // « property on null » et le job repartirait en file à chaque tentative.
        if ($service === null) {
            return;
        }

        // Un nom unique par tentative : deux exports lancés en même temps ne
        // doivent pas s'écraser l'un l'autre.
        $chemin = 'exports/' . $this->filename . '-' . Str::random(8) . '.xlsx';

        // Le dossier doit exister avant que ZipArchive n'écrive dedans : il n'est
        // pas versionné, et storage/ est vide sur un serveur fraîchement déployé.
        Storage::disk('local')->makeDirectory('exports');

        $cheminComplet = Storage::disk('local')->path($chemin);

        $service->ecrireClasseur($cheminComplet);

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
     * Les producteurs que ce job exporterait.
     *
     * Conservée publique : c'est par elle qu'on vérifie le cloisonnement et les
     * filtres sans exécuter handle(), qui fabrique un fichier et ENVOIE UN MAIL.
     */
    public function query(): Builder
    {
        $service = $this->service();

        if ($service === null) {
            // Pas d'utilisateur, donc aucun périmètre : on ferme. Jamais « tout »
            // par défaut — un cloisonnement qui échoue doit fermer, pas ouvrir.
            return Farmer::query()->whereRaw('1 = 0');
        }

        return $service->query();
    }

    /** Le service, ou null si l'utilisateur d'origine n'existe plus. */
    private function service(): ?FarmerExportService
    {
        $user = User::find($this->userId);

        if ($user === null) {
            return null;
        }

        $campagne = $this->contexte['year_id'] ?? null;

        // ⚠️ Pas de campagne = pas de filtre d'activité, et surtout PAS un repli
        // silencieux sur la campagne en cours : l'utilisateur a choisi « toutes
        // les campagnes », le fichier doit les contenir toutes.
        $debut = $this->contexte['start_date'] ?? null;
        $fin = $this->contexte['end_date'] ?? null;

        if ($campagne) {
            $periode = CampagnePeriode::pour($campagne, $debut, $fin);
        } elseif ($debut || $fin) {
            // ⚠️ « Toutes les campagnes » AVEC des dates : le fichier doit être
            // borné comme l'écran l'était. L'oublier ici rendrait un export plus
            // large que la liste dont il est parti — et rien ne le signalerait.
            $periode = CampagnePeriode::sansCampagne($debut, $fin);
        } else {
            $periode = null;
        }

        $criteres = (array) ($this->contexte['advanced'] ?? []);
        $criteres['search'] = $this->contexte['search'] ?? null;

        return new FarmerExportService($user, $periode, $criteres);
    }
}
