<?php

namespace App\Http\Livewire\Agribusiness;

use Livewire\Component;
use App\Jobs\ExportAgribusinessDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class AgribusinessExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryAgribusiness, $userId, $delegationCoop;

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
        
        ExportAgribusinessDataJob::dispatch($this->userId, $this->email, 'document-liste-des-cooperatives-'.date('d-m-Y-H-m'), $this->delegationCoop);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
       
    }

    public function render()
    {
        return view('livewire.agribusiness.agribusiness-excel');
    }
}
