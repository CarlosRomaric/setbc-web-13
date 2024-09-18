<?php

namespace App\Http\Livewire\Magasinier;

use App\Models\User;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class MagasinierExcel extends Component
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
        $data = $this->getDataForExport();
        return Excel::download(new ExportExcel($data), 'document-liste-magasinsiers-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExport()
    {
        $data = [];
       
        if($this->query()->count() > 0){
            foreach ($this->query()->get() as  $row) {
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
    
                if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){
    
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
            if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){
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
      

        return $data;
    }

    public function query(): Builder
    {
    	
    	if(auth()->user()->type=="DELEGATION"){
        
    		$query =  User::query()
                ->orderByDesc('created_at')
	            ->where('type', '=', 'MAGASINIER')
            	->with('agribusiness')
           		->whereHas('agribusiness', function ($query) {
                	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	});
        
        }


        if(auth()->user()->type=="COOPERATIVE" || auth()->user()->type=="COOPERATIVE-SUPERVISEUR" || auth()->user()->type=="ADG"){
        
    		$query =  User::query()
                ->orderByDesc('created_at')
	            ->where('type', '=', 'MAGASINIER')
            	->where('agribusiness_id','=',auth()->user()->agribusiness_id);
        
        }
            if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="AUTRES"){

                $query =  User::query()
                    ->with('agribusiness')
                    ->retrievingByType()
                    ->orderByDesc('created_at')
                    ->where('type', '=', 'MAGASINIER');

                    
        }
       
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
        return view('livewire.magasinier.magasinier-excel');
    }
}
