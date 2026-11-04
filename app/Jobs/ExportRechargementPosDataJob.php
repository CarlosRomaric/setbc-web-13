<?php

namespace App\Jobs;

use App\Models\Rechargement;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ExportRechargementPosDataJob implements ShouldQueue
{


    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $queryRechargementPos;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryRechargementPos, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryRechargementPos = $queryRechargementPos;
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
        // Extraire les paramètres
        $userId = $this->queryRechargementPos['userId'] ?? null;
        $search = $this->queryRechargementPos['search'] ?? null;
        // ⚠️ LA PÉRIODE CHOISIE DANS LA FENÊTRE PASSE AVANT CELLE DU TABLEAU.
        // L'ordre était inversé : un filtre de date resté posé sur le tableau
        // écrasait la période que la fenêtre venait d'exiger, et l'utilisateur
        // recevait une autre période que celle demandée. Le tableau ne sert
        // plus que de repli (job mis en file avant le déploiement).
        $startDate = $this->startDate ?: ($this->queryRechargementPos['start_date'] ?? null);
        $endDate = $this->endDate ?: ($this->queryRechargementPos['end_date'] ?? null);
        $selectedStatus = $this->queryRechargementPos['selectedStatus'] ?? null;

        $query = $this->query([
            'userId' => $userId,
            'search' => $search,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'selectedStatus' => $selectedStatus
        ]);

        $data = [];
        $hasData = false;

        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $data[]= [
                'Reference'=>$row->reference,
                'Point de vente'=>$row->autor,
                'Montant (FCFA)'=>$row->amount,
                'Date de la Demande'=>date('d/m/Y', strtotime($row->created_at)),
                'Heure de la Demande'=>date('H:i:s', strtotime($row->created_at)),
            ];
        });

        if(!$hasData){
            $data[]= [
                'Reference'=>'',
                'Point de vente'=>'',
                'Montant (FCFA)'=>'',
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

    public function query($queryRechargementPos)
    {
        // Extraire les paramètres
        $userId = $queryRechargementPos['userId'] ?? null;
        $search = $queryRechargementPos['search'] ?? null;
        $startDate = $queryRechargementPos['start_date'] ?? null;
        $endDate = $queryRechargementPos['end_date'] ?? null;
        $selectedStatus = $queryRechargementPos['selectedStatus'] ?? null;

        // Récupérer les données de l'utilisateur connecté
        $user = $userId ? \App\Models\User::find($userId) : null;
        $agribusiness_id = $user ? $user->agribusiness_id : null;

        // Construire la requête avec les mêmes filtres que RechargementPosTable
        $query = Rechargement::query()
            ->orderBy('created_at','DESC')
            ->where('type','=','POS')
            ->with('user')
            ->whereHas('user', function($query) use ($agribusiness_id){
                $query->where('agribusiness_id','=',$agribusiness_id);
            })
            ->when($search, function ($query, $search) use ($agribusiness_id) {
                $query->where(function ($query) use ($search, $agribusiness_id) {
                    $query->where('reference', 'like', '%' . $search . '%')
                        ->orWhere('autor', 'like', '%' . $search . '%')
                        ->orWhere('title', 'like', '%' . $search . '%')
                        ->orWhere('amount', 'like', $search)
                        ->orWhereDate('created_at', '=', date('Y-m-d', strtotime($search)));
                })->whereHas('user', function ($query) use ($agribusiness_id) {
                    $query->where('agribusiness_id', '=', $agribusiness_id);
                });
            })
            ->when($startDate, function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($endDate, function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });

        if($selectedStatus !=='tout'){
            if($selectedStatus == 'en attente'){
                $query->where('status','PENDING');
            }else{
                $query->where('status','<>','PENDING');
            }
        }

        return $query;
    }
}
