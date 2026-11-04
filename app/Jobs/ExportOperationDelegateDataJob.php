<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\User;
use Illuminate\Bus\Queueable;

use App\Models\OperationsDelegate;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class ExportOperationDelegateDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryOperationDelegates;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryOperationDelegates, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryOperationDelegates = $queryOperationDelegates;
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
        $data = [];

        // Récupérer les paramètres de la requête
        $operationDelegateIds = $this->queryOperationDelegates['ids'] ?? [];
        $search = $this->queryOperationDelegates['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryOperationDelegates['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryOperationDelegates['end_date'] ?? null;
        $user = User::find($this->queryOperationDelegates['userId']);
        // Construire la requête
        $query = OperationsDelegate::query()
            ->with('initiator', 'delegue')
            ->orderByDesc('created_at');

        if (!empty($operationDelegateIds)) {
            $query->whereIn('id', $operationDelegateIds);
        }

        if ($search) {
            $query->where('amount','like','%'.$search.'%');
            $query->orWhere('libelle','like','%'.$search.'%');

            $query->orWhereHas('initiator',function($subquery) use ($search, $user){
                $subquery->where('lastname','like','%'.$search.'%')
                    ->where('agribusiness_id',$user->agribusiness_id);

                $subquery->orWhere('firstname','like','%'.$search.'%')
                    ->where('agribusiness_id',$user->agribusiness_id);
            });

            $query->orWhereHas('delegue',function($subquery) use ($search, $user){
                $subquery->where('lastname','like','%'.$search.'%')
                    ->where('agribusiness_id',$user->agribusiness_id);

                $subquery->orWhere('firstname','like','%'.$search.'%')
                    ->where('agribusiness_id',$user->agribusiness_id);
            });
        }

        // Filtrer par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($startDate ?: null, $endDate ?: null)->appliquerA($query, 'created_at');

        // Appliquer le filtre d'agribusiness
        $query->whereHas('initiator',function($query_sub) use ($user){
            $query_sub->where('agribusiness_id','=', $user->agribusiness_id);
        });

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $data[]= [
                'Libellé'=>$row->libelle,
                'Initiateur'=>$row->initiator->lastname.' '.$row->initiator->firstname,
                'Délégué'=>$row->delegue->firstname.'  '.$row->delegue->lastname,
                'Montant (FCFA)'=>$row->amount,
                'Date'=>date('d/m/Y ',strtotime($row->created_at)),
                'Heure'=>date('H:i:s',strtotime($row->created_at)),
              ];
        });

        if (empty($data)) {
            $data[]= [
                'Libellé'=>'',
                'Initiateur'=>'',
                'Délégué'=>'',
                'Montant (FCFA)'=>'',
                'Date'=>'',
                'Heure'=>'',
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
}
