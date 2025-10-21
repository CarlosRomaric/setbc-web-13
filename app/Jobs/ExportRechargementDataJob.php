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
        $rechargementIds = collect($this->queryRechargement)->pluck('id');
        
        $query = Rechargement::whereIn('id', $rechargementIds);
        
        if ($this->startDate && $this->endDate) {
            $query = $query->whereBetween('created_at', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query = $query->where('created_at', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query = $query->where('created_at', '<=', $this->endDate);
        }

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
            ])->subject('SETBC | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
       
    }
}
