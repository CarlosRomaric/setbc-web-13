<?php

namespace App\Http\Livewire\Reclamation;

use App\Models\Reclamation;
use Livewire\Component;
use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class ReclamationShow extends ModalComponent
{

    use LivewireAlert, WithFileUploads;
    public $data;
   
    public $reclamation, $reclamationId, $reference;
    public $nameStorage, $villageStorage, $departement, $cooperative, $matriculeCooperative;
    public $fullname, $email, $contact, $typeReclamation, $description, $pieceJointe;
    public $loading = false;

    
    public function mount()
    {
        
        $this->reclamation = Reclamation::where('id', '=', $this->reclamationId)->first();
        $this->reference = $this->reclamation->reference;
        $this->data = json_decode($this->reclamation->message_content, true);
    }

    public function render()
    {
        return view('livewire.reclamation.reclamation-show');
    }
}
