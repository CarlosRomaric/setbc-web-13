<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;


class ExportAlertActivationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAlertActivation;
    public $email;
    public $filename;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAlertActivation, $email, $filename)
    {
        $this->queryAlertActivation = $queryAlertActivation;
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
        $UserIds = collect($this->queryAlertActivation)->pluck('id');

        $user = User::whereIn('id',$UserIds)->get();
        $data = [];
        if($user->count()>0){
            foreach ($user as $row) {
                $data[]=[
                   'Nom'=>$row->firstname ?? '',
                   'Prenom'=>$row->lastname ?? '',
                   'Coopérative/Acheteur'=>$row->agribusiness?->sigle ?? '',
                   'Téléphone Coop.'=>$row->agribusiness?->phone ?? '',
                   'Date Demande'=>date('d/m/Y',strtotime($row->created_at)),
                   'Heure'=>date('H:i:s', strtotime($row->created_at))
                ];
       
               }
        }else{
            $data[]=[
                'Nom'=>'',
                'Prenom'=>'',
                'Coopérative/Acheteur'=>'',
                'Téléphone Coop.'=>'',
                'Date Demande'=>'',
                'Heure'=>''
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
