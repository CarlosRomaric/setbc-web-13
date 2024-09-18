<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\DelegueSave;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportDelegueSaveJobData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegueSave;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryDelegueSave, $email, $filename)
    {
        $this->queryDelegueSave = $queryDelegueSave;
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
        $delegueSaveIds = collect($this->queryDelegueSave)->pluck('id');

        $delegueSave = DelegueSave::whereIn('id',$delegueSaveIds)->get();

        if($delegueSave->count()>0){
            foreach ($delegueSave as $row) {
                if($row->status==0):
                    $status = 'En attente de validation CCC';
                elseif($row->status==1):
                    $status = User::where('username_panelys', '=', $row->username)->count()==1 ? "Délégué créé" : "Validation PUSH en attente";
                elseif($row->status==3):
                    $satus = 'Création de compte refusé';
                endif;
                $data[]=[
                    'Matricule'=>''.$row->reference.'',
                    'Nom et Prénoms'=>$row->lastname.' '.$row->firstname,
                    'Contact'=>$row->phone,
                    'statut'=>$status,
                    'Date de creation'=>date('Y-m-d', strtotime($row->created_at)),
                ];
            }
        }else{
            $data[]= [
                'Matricule'=>'',
                    'Nom et Prénoms'=>'',
                    'Contact'=>'',
                    'statut'=>'',
                    'Date de creation'=>'',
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
