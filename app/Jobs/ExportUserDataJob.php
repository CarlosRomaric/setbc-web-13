<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportUserDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryUsers;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryUsers, $email, $filename)
    {
        $this->queryUsers = $queryUsers;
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
        $userIds = collect($this->queryUsers)->pluck('id');

        $users = User::whereIn('id',$userIds)->get();

        if($users->count()>0)
        {
            foreach ($users as  $row) {
              
            
                    $numeroTelephone =  $row->phone; // Numéro de téléphone sans formatage
        
                    // Diviser la chaîne de caractères en groupes de deux chiffres
                    $groupes = str_split($numeroTelephone, 2);
                
                    // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);
                    $name="";
                    if($row->type == "ACHETEUR" || $row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE"   || $row->type == "PISTEUR"){
                        if($row->type == "ACHETEUR"){
                            $name= $numeroTelephoneFormate.' '. $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "";               
                        }
                        if($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR"){
                            $name = $numeroTelephoneFormate;
                        }
                        if($row->type == "PISTEUR"){
                            $name = $row->buyer->type.': '.$row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname;
                        }
                    }
                    $role  = [];
                    foreach ($row->roles as $value) {
                       $role = $value->name .' ';
                    }
        
                   $data[]=[
                       'Nom & Prénoms'=> $name,
                       'Email'=>$row->email,
                       'Role'=>$role,
                       'Crée le '=>date('d-m-Y',strtotime($row->created_at)),
                   ];
               
            }
        }else{
                    $data[]=[
                        'Nom & Prénoms'=> '',
                        'Email'=>'',
                        'Role'=>'',
                        'Crée le '=>'',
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
