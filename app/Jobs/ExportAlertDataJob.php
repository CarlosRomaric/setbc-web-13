<?php

namespace App\Jobs;

use App\Models\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportAlertDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAlert;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAlert, $email, $filename)
    {
        $this->queryAlert = $queryAlert;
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
        $alertIds = collect($this->queryAlert)->pluck('id');
        $alerts = Alert::whereIn('id',$alertIds)->get();
        if($alertIds->count() > 0){
            foreach ($alerts as $row) {
                $state = $row->state==0 ? 'En attente'  : 'Validée';
                $state = $row->state==3 ? 'Refusée'  : $state;

                $data[]=[
                    'Coopérative/Acheteur'=>$row->order->user->agribusiness->name ?? $row->order->user->buyer->name ?? $row->order->user->buyer->firstname.' '.$row->order->user->buyer->lastname,
                    'Message'=>$row->message,
                    'statut'=>$state,
                    'Date de commande'=>date('d-m-Y',strtotime($row->created_at)),
                    'Heure'=>date('H:i:s', strtotime($row->created_at))
                ];
            }
        }else{
            $data[]=[
                'Coopérative/Acheteur'=>'',
                'Message'=>'',
                'statut'=>'',
                'Date de commande'=>'',
                'Heure'=>''
            ];
        }
        
        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SETBC | Extraction en excel Cooperative')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
        
    }
}
