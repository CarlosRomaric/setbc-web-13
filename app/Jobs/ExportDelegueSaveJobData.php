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
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportDelegueSaveJobData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $userId;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename)
    {
        $this->userId = $userId;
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
        $queryDelegueSave = $this->query()->get();
        $delegueSaveIds = collect($queryDelegueSave)->pluck('id');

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
                    'Statut'=>$status,
                    'Date de creation'=>date('d/m/Y', strtotime($row->created_at)),
                    'Heure de creation'=>date('H:i:s', strtotime($row->created_at)),
                ];
            }
        }else{
            $data[]= [
                'Matricule'=>'',
                    'Nom et Prénoms'=>'',
                    'Contact'=>'',
                    'statut'=>'',
                    'Date de creation'=>'',
                    'Heure de creation'=>'',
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


    public function query(): Builder
    {
        $user = User::where('id',$this->userId)->first();
        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR"){

            return DelegueSave::query()
                ->where('agribusiness_id', '=', $user->agribusiness_id)
                ->where('status', '<>', 2)
                ->orderByDesc('created_at');

        }else{

            return DelegueSave::query()
                ->where('status', '<>', 2)
                ->orderByDesc('created_at');

        }
    }
}
