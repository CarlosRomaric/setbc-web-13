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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class ExportMagasinierJobData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;


    public $email;
    public $filename;
    public $userId;
    public $queryMagasinier;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename)
    {
      $this->email = $email;
      $this->filename = $filename;
      $this->userId = $userId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Log::info($this->userId);
        $user = User::where('id',$this->userId)->first();
        $this->queryMagasinier = $this->query()->get();
        $magasinierIds =  collect($this->queryMagasinier)->pluck('id');
        $magasinier = User::whereIn('id', $magasinierIds)->get();

        if($magasinier->count()>0){
            $data = [];
       

            foreach ($magasinier as  $row) {
                $numeroTelephone =  $row->phone; // Numéro de téléphone sans formatage

                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);
                
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
                $nomPrenoms = $row->lastname.' '.$row->firstname;

                if($row->type=="ACHETEUR" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type=="DELEGUE" || $row->type == "PISTEUR"){

                    if($row->type=="ACHETEUR"){
                        $nomPrenoms += ' '.$numeroTelephoneFormate.' '.$row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "";
                    }

                    if($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR"){
                        $nomPrenoms +=' '.$numeroTelephoneFormate;
                    }

                    if($row->type == "PISTEUR"){
                        $nomPrenoms += ' '.$row->buyer->type;
                        $nomPrenoms +=' '.$row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname;
                    }

                
                }

                if($user->type=="CONSEIL" || $user->type=="DELEGATION" || $user->type=="DEVELOPER"){

                    $data[]=[
                        'Matricule'=>$row->reference,
                        'Nom et prénoms'=>$nomPrenoms,
                        'Coopérative'=>$row->agribusiness->sigle,
                        'Contact'=>$row->phone
                    ];

                }else{

                    $data[]=[
                        'Matricule'=>$row->reference,
                        'Nom et prénoms'=>$nomPrenoms,
                        'Contact'=>$row->phone
                    ];

                }

           
            }
        }else{
            if($user->type=="CONSEIL" || $user->type=="DELEGATION" || $user->type=="DEVELOPER"){

                $data[]=[
                    'Matricule'=>'',
                    'Nom et prénoms'=>'',
                    'Coopérative'=>'',
                    'Contact'=>''
                ];

            }else{

                $data[]=[
                    'Matricule'=>'',
                    'Nom et prénoms'=>'',
                    'Contact'=>''
                ];

            }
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
        Log::info($user->type);
    	if($user->type=="DELEGATION"){
        
    		return User::query()
                ->orderByDesc('created_at')
	            ->where('type', '=', 'MAGASINIER')
            	->with('agribusiness')
           		->whereHas('agribusiness', function ($query) use ($user) {
                	$query->where('delegation_id', '=', $user->delegation_id);
            	});
        
        }


        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG"){
        
    		return User::query()
                ->orderByDesc('created_at')
	            ->where('type', '=', 'MAGASINIER')
            	->where('agribusiness_id','=',$user->agribusiness_id);
        
        }
            if($user->type=="CONSEIL" || $user->type=="AUTRES"){
                
                return User::query()
                    ->with('agribusiness')
                    //->retrievingByType()
                    ->orderByDesc('created_at')
                    ->where('type', '=', 'MAGASINIER');
        }
       
    
        
    }
}
