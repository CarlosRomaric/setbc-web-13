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
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryRechargementPos, $email, $filename)
    {
        $this->queryRechargementPos = $queryRechargementPos;
        $this->email = $email;
        $this->filename = $filename;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $rechargementIds = collect($this->queryRechargementPos)->pluck('id');

        $rechargement = Rechargement::whereIn('id',$rechargementIds)->get();
        
        $data = [];
       
        if($rechargement->count()>0){

        
            foreach ($rechargement as $row) {
               
                $data[]= [
                    'Intitule'=>$row->title,
                    'PDV'=>$row->user->lastname.' '.$row->user->firstname,
                    'Montant (FCFA)'=>$row->amount,
                    
                    'Date de la Demande'=>date('d-m-Y', strtotime($row->created_at)),
                    'Heure de la Demande'=>date('H:i:s', strtotime($row->created_at)),
                ];
            }
        }else{
            $data[]= [
                'Intitule'=>'',
                'PDV'=>'',
                'Montant (FCFA)'=>'',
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
