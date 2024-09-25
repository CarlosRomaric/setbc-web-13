<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportOperationDelegateDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryOperationDelegates;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($email, $filename, $queryOperationDelegates)
    {
        $this->queryOperationDelegates = $queryOperationDelegates;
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
        if($this->queryOperationDelegates->count()>0){
            foreach ($this->queryOperationDelegates as $row) {
                $data[]= [
                    'Libellé'=>$row->libelle,
                    'Initiateur'=>$row->initiator->lastname.' '.$row->initiator->firstname,
                    'Délégué'=>$row->delegue->firstname.'  '.$row->delegue->lastname,
                    'Montant (FCFA)'=>$row->amount,
                    'Date du rechargement'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
                  ];
               }
        }else{
            $data[]= [
                'Libellé'=>'',
                'Initiateur'=>'',
                'Délégué'=>'',
                'Montant (FCFA)'=>'',
                'Date du rechargement'=>'',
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
