<?php

namespace App\Http\Livewire\User;

use App\Jobs\ExportUserDataJob;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class UserExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryUsers;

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
      
        ExportUserDataJob::dispatch($this->queryUsers, $this->email, 'document-liste-des-utilisateurs-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
       
    }

    public function render()
    {
        return view('livewire.user.user-excel');
    }
}
