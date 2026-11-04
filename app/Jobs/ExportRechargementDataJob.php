<?php

namespace App\Jobs;

use App\Models\Rechargement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ExportRechargementDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryRechargement;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryRechargement, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryRechargement = $queryRechargement;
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
        $query = $this->query($this->criteres());

        $data = [];
        $hasData = false;
        
        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            if($row->status=="PENDING"){
                $status = 'EN ATTENTE';
            }else{
                $status = 'EFFECTUE';
            }
          $data[]= [
            'Libelle'=>$row->title,
            'Initiateur'=>$row->user->lastname.' '.$row->user->firstname,
            'Montant (FCFA)'=>$row->amount,
            'Statut'=>$status,
            'Date de la Demande'=>date('d/m/Y', strtotime($row->created_at)),
            'Heure de la Demande'=>date('H:i:s', strtotime($row->created_at)),
          ];
        });
        
        if (!$hasData) {
            $data[]= [
                'Libelle'=>'',
                'Initiateur'=>'',
                'Montant (FCFA)'=>'',
                'Statut'=>'',
                'Date de la Demande'=>'',
                'Heure de la Demande'=>'',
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
     * Les critères réellement appliqués à l'extraction.
     *
     * ⚠️ LA PÉRIODE CHOISIE DANS LA FENÊTRE PASSE AVANT CELLE DU TABLEAU.
     *
     * La fenêtre d'export OBLIGE l'utilisateur à saisir une date de début et
     * une date de fin, et les transmet au job ($startDate, $endDate). Mais
     * handle() ne lisait que les filtres du tableau (queryRechargement), le
     * plus souvent vides : l'utilisateur demandait « mars 2026 » et recevait
     * TOUT l'historique de sa coopérative, sans le moindre message.
     *
     * Les filtres du tableau ne servent plus que de repli, si un job a été mis
     * en file sans période (ancien job encore en attente au déploiement).
     */
    public function criteres(): array
    {
        $tableau = is_array($this->queryRechargement) ? $this->queryRechargement : [];

        return [
            'userId' => $tableau['userId'] ?? null,
            'search' => $tableau['search'] ?? null,
            'start_date' => $this->startDate ?: ($tableau['start_date'] ?? null),
            'end_date' => $this->endDate ?: ($tableau['end_date'] ?? null),
            'selectedStatus' => $tableau['selectedStatus'] ?? null,
        ];
    }

    public function query($queryRechargement)
    {
        // Extraire les paramètres
        $userId = $queryRechargement['userId'] ?? null;
        $search = $queryRechargement['search'] ?? null;
        $startDate = $queryRechargement['start_date'] ?? null;
        $endDate = $queryRechargement['end_date'] ?? null;
        $selectedStatus = $queryRechargement['selectedStatus'] ?? null;
        
        // Récupérer les données de l'utilisateur connecté
        $user = $userId ? \App\Models\User::find($userId) : null;
        $agribusiness_id = $user ? $user->agribusiness_id : null;
        
        // Construire la requête avec les mêmes filtres que RechargementTable
        $query = Rechargement::query()
            ->orderBy('created_at', 'DESC')
            ->where(function ($query) {
                $query
                    ->where('type', 'BANQUE')
                    ->orWhereNull('type');
            })
            ->with('user')
            ->when($search, function ($query, $search) use ($agribusiness_id) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', '%' . $search . '%')
                        ->orWhere('reference', 'like', $search)
                        ->orWhere('amount', 'like', $search)
                        ->orWhere('autor', 'like', '%' . $search . '%')
                        ->orWhereDate('created_at', '=', date('Y-m-d', strtotime($search)));
                })->whereHas('user', function ($query) use ($agribusiness_id) {
                    $query->where('agribusiness_id', '=', $agribusiness_id);
                });
            })->when($startDate, function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($endDate, function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            })
            ->whereHas('user', function ($query) use ($agribusiness_id) {
                $query->where('agribusiness_id', '=', $agribusiness_id);
            });

        if ($selectedStatus !== 'tout') {
            if ($selectedStatus == 'en attente') {
                $query->where('status', 'PENDING');
            } else {
                $query->where('status', '<>', 'PENDING');
            }
        }

        return $query;
    }
}
