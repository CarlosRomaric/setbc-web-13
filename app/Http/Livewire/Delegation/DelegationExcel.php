<?php

namespace App\Http\Livewire\Delegation;

use App\Jobs\ExportDelegationDataJob;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class DelegationExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryDelegation;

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
      
        ExportDelegationDataJob::dispatch($this->queryDelegation, $this->email, 'document-liste-des-delegations-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
       
    }

    public function render()
    {
        return view('livewire.delegation.delegation-excel');
    }
}
