<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Maatwebsite\Excel\Facades\Excel;

class ExportAdgDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAdg;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAdg, $email, $filename)
    {
        $this->queryAdg = $queryAdg;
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
        $data = [];
       
        
        $adgIds = collect($this->queryAdg)->pluck('id');
 
        $adgs = User::whereIn('id',$adgIds)->get();
         //dd($adgs);
         if($adgs->count() > 0){
             foreach ($adgs as $row) {
                 
                 if (isset($row->sender)) {
                     $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage
                     
                     // Extraire les 3 premiers chiffres
                     $firstThreeDigits = substr($numeroTelephone, 0, 3);
         
                     // Extraire les chiffres restants
                     $remainingDigits = substr($numeroTelephone, 3);
         
                     // Diviser la chaîne de caractères en groupes de trois chiffres
                     $groupes = str_split($remainingDigits, 2);
                     // Joindre les groupes avec des espaces
                     $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
             }else {
                     
                     $numeroTelephone =  $row->phone;
                     // Diviser la chaîne de caractères en groupes de deux chiffres
                     $groupes = str_split($numeroTelephone, 2);
                 
                     // Joindre les groupes avec des espaces
                     $numeroTelephoneFormate = implode(' ', $groupes);
             }
                 $data[]=[
                     "Matricule"=>$row->reference,
                     'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                     'Contact'=>$numeroTelephoneFormate
                 ];
             }
         
         }else{
             $data[]=[
                 "Matricule"=>'',
                 'Nom & Prénoms'=>'',
                 'Contact'=>''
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
