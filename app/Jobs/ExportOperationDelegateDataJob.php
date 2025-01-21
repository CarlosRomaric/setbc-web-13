<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use App\Models\OperationsDelegate;

use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Contracts\Queue\ShouldBeUnique;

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
    public function __construct($queryOperationDelegates,$email, $filename)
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
        $operationDelegateIds = $this->queryOperationDelegates;

        $operationDelegate = OperationsDelegate::whereIn('id',$operationDelegateIds)->get();

        if($operationDelegate->count()>0){
            foreach ($operationDelegate as $row) {
                $data[]= [
                    'Libellé'=>$row->libelle,
                    'Initiateur'=>$row->initiator->lastname.' '.$row->initiator->firstname,
                    'Délégué'=>$row->delegue->firstname.'  '.$row->delegue->lastname,
                    'Montant (FCFA)'=>$row->amount,
                    'Date du rechargement'=>date('d/m/Y H:i:s',strtotime($row->created_at)),
                    'Heure du rechargement'=>date('H:i:s',strtotime($row->created_at)),
                  ];
               }
        }else{
            $data[]= [
                'Libellé'=>'',
                'Initiateur'=>'',
                'Délégué'=>'',
                'Montant (FCFA)'=>'',
                'Date du rechargement'=>'',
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
