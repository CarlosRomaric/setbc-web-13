<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;

/**
 * ============================================================================
 *  LE CLASSEUR DES ÉLÉMENTS D'UN CHARGEMENT
 * ============================================================================
 *
 * Prépare l'extraction en tâche de fond et l'envoie par mail. La période est
 * facultative : sans dates, c'est TOUT le chargement qui part (voir
 * ChargementItemExcel, la fenêtre qui déclenche ce job).
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ UN FICHIER PARTI PAR MAIL NE SE RATTRAPE PAS
 * ----------------------------------------------------------------------------
 *
 * D'où la façon dont le périmètre est écrit plus bas : le chargement ciblé est
 * EXIGÉ, et non « appliqué s'il est présent ». Voir donnees() pour le détail du
 * défaut que cela ferme.
 */
class ExportChargementItemDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryChargementItem;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryChargementItem, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryChargementItem = $queryChargementItem;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = $this->donnees();

        // null (et non un tableau vide) = rien ne DOIT être exporté. On n'envoie
        // alors aucun mail : un classeur vide laisserait croire que le
        // chargement ne contient rien.
        if ($data === null) {
            return;
        }

        if (empty($data)) {
            $data[] = [
                'Quantité chargée (kg)' => '',
                'Producteur' => '',
                'scellé' => '',
                'Magasinier' => '',
                'Délégué' => '',
                'Date' => '',
                'Heure' => ''
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SNT | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }

    /**
     * Les lignes du classeur.
     *
     * Extraite de handle() pour être TESTABLE : tant que la requête vivait au
     * milieu de l'envoi du mail, aucun test ne pouvait vérifier ce que le
     * fichier contient — or c'est précisément ce qui compte ici.
     *
     * @return array|null  Les lignes, ou null si rien ne doit être exporté.
     */
    public function donnees(): ?array
    {
        $data = [];

        // Récupérer les paramètres de la requête
        $user = User::find($this->queryChargementItem['userId'] ?? null);
        $startDate = $this->startDate ?? $this->queryChargementItem['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryChargementItem['end_date'] ?? null;
        $chargement_id = $this->queryChargementItem['chargement_id'] ?? null;

        // ------------------------------------------------------------------
        //  LE PÉRIMÈTRE : UN CHARGEMENT, ET UN SEUL
        // ------------------------------------------------------------------
        //
        // ⚠️ CE FILTRE N'EST PLUS CONDITIONNEL, ET C'EST LE POINT IMPORTANT.
        //
        // Avant, le filtre sur le chargement — et avec lui le cloisonnement par
        // coopérative, écrit dans le même « if » — ne s'appliquait QUE si un
        // chargement_id était présent. Or ce chargement_id vient de la SESSION
        // (voir ChargementItemTable), et une session vide donne null : le
        // filtre DISPARAISSAIT alors, et le classeur partait avec la totalité
        // des éléments de chargement de la base, toutes coopératives mêlées.
        //
        // Tant que les deux dates étaient obligatoires, ce défaut restait borné
        // à une semaine de données. Rendre la période facultative lui retirerait
        // ce garde-fou accidentel : il faut donc le fermer d'abord.
        //
        // C'est le même défaut que ExportChargementDataJob a déjà connu, et que
        // ChargementExportScopeTest protège depuis : une restriction qui
        // DISPARAÎT, au lieu d'être absente, ne se remarque pas à l'usage.
        if (empty($chargement_id)) {
            Log::warning('Export des éléments de chargement abandonné : aucun chargement ciblé.', [
                'email' => $this->email,
                'user_id' => $this->queryChargementItem['userId'] ?? null,
            ]);

            return null;
        }

        // Construire la requête
        $query = ChargementItem::query()
            ->with('sealed', 'user')
            ->where('chargement_id', '=', $chargement_id)
            ->orderByDesc('created_at');

        // Cloisonnement par coopérative, pour les comptes qui en ont une : un
        // gérant ne doit pas pouvoir extraire le chargement d'une autre
        // coopérative en changeant l'identifiant.
        //
        // Les profils nationaux et régionaux (ADMIN, CONSEIL, DELEGATION) n'ont
        // pas de coopérative : leur appliquer ce filtre ne les restreindrait
        // pas, il leur renverrait un fichier vide. Ils restent bornés au
        // chargement demandé, ce qui est le périmètre de cet écran.
        if ($user && $user->agribusiness_id) {
            $query->whereHas('user', function ($q) use ($user) {
                $q->where('agribusiness_id', '=', $user->agribusiness_id);
            });
        }

        // Filtrer par date si les dates sont spécifiées. Deux bornes absentes =
        // tout le chargement, ce qui est le cas courant depuis que la période
        // est facultative.
        if ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $data[] = [
                'Quantité chargée (kg)' => $row->weight,
                'Producteur' => $row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname,
                'scellé' => ' '.$row->sealed->code.'',
                'Magasinier' => $row->user->firstname.' '.$row->user->lastname,
                'Délégué' => $row->sealed->purchaseItem->first()->purchase->user->lastname.' '.$row->sealed->purchaseItem->first()->purchase->user->firstname,
                'Date' => date("d-m-Y",strtotime($row->created_at)),
                'Heure' => date("H:i:s",strtotime($row->created_at)),
            ];
        });

        return $data;
    }
}
