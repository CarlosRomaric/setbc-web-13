<?php

namespace App\Http\Livewire\FarmerKo;

use Livewire\Component;
use App\Models\FarmerKo;
use App\Jobs\ExportExcelJob;
use Illuminate\Database\Eloquent\Builder;

class FarmerKoExcel extends Component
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
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-producteurs-non-activés'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-magasins-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        if($this->query()->count()>0 && $this->query()->count()<0){

        
        foreach ($this->query()->get() as $row) {

            $data[]=[
                'Matricule'=>$row->identifier,
                'Producteur'=> $row->civility.' '.$row->lastname.' '.$row->firstname.' '.$row->phone,
                'Ancien/Autre numéro'=>$row->older_phone,
                'Date de naissance'=>custom_date($row->birthday)." ".$row->birth_place,
                'Département/Délégation'=>`$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                'Sous préfecture'=> $row->sub_prefecture,
                'Résidence'=> $row->residence,
            ];
        }
     }else{
        session()->flash('message', 'les données de votre fichier excel sont trop nombreux ');
     }
        return $data;
    }

    public function query(): Builder
    {
        $query =  FarmerKo::query()
            ->orderByDesc('created_at')
            ->latest();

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
        return view('livewire.farmer-ko.farmer-ko-excel');
    }
}
