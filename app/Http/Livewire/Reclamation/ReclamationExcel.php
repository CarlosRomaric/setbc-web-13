<?php

namespace App\Http\Livewire\Reclamation;

use App\Jobs\ReclamationDataJob;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class ReclamationExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $userId;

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
        ReclamationDataJob::dispatch($this->userId, $this->email, 'document-historique-des-reclamations-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.reclamation.reclamation-excel');
    }
}
