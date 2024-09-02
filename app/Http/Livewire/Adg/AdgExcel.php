<?php

namespace App\Http\Livewire\Adg;

use App\Models\User;
use Livewire\Component;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class AdgExcel extends Component
{
    public $date_debut, $date_fin;
    public function rules()
    {
        $rules = [
            'date_debut' => 'required|date',
            'date_fin' => 'required|after:date_debut'
        ];

        return $rules;
    }

    public function exportSelected()
    {
        $this->validate();
        $data = $this->getDataForExcel();
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-gestionnaire-de-chargement-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-gestionnaire-de-chargement-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];

        
        if($this->query()->count() > 0){
            foreach ($this->query()->get() as $row) {
                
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

        return $data;
      
    }

    public function query(): Builder
    {
        if(auth()->user()->type=="COOPERATIVE"){
            $query =  User::query()
            ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
            ->retrievingByType()
            ->where('type', '=', 'ADG');
        }
             $query =  User::query()
            ->retrievingByType()
            ->where('type', '=', 'ADG');

        if ($this->date_debut && $this->date_fin) {
            $query->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $query->where('created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $query->where('created_at', '<=', $this->date_fin);
        }

        return $query;
    }

    public function render()
    {
        return view('livewire.adg.adg-excel');
    }
}
