<?php

namespace App\Http\Livewire\Adg;


use App\Jobs\ExportAdgDataJob;
use LivewireUI\Modal\ModalComponent;

use Jantinnerezo\LivewireAlert\LivewireAlert;


class AdgExcel extends ModalComponent
{
    use LivewireAlert;

    public $queryAdg;
    public $email;
    public function rules()
    {
        $rules = [
            'email' => 'required|email',
        ];

        return $rules;
    }

    public function exportSelected()
    {
        
        $this->validate();
        
        ExportAdgDataJob::dispatch($this->queryAdg, $this->email, 'document-liste-gestionnaire-de-chargement-'.date('d-m-Y-H-m'));
       
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
        
    }

    public function render()
    {
        return view('livewire.adg.adg-excel');
    }
}
