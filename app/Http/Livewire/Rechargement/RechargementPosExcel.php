<?php

namespace App\Http\Livewire\Rechargement;

use Livewire\Component;
use App\Jobs\ExportExcelJob;

class RechargementPosExcel extends Component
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
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-des-opérations-débit-crédit-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-des-opérations-débit-crédit-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-pos-excel');
    }
}
