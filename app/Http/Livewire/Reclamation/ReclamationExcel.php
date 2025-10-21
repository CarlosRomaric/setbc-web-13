<?php

namespace App\Http\Livewire\Reclamation;

use App\Jobs\ReclamationDataJob;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Illuminate\Support\Facades\Auth;

class ReclamationExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryReclamation;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';

    public function rules()
    {
        $rules = [
          'email' => 'required|email',
          'startDate' => 'nullable|date',
          'endDate' => 'nullable|date',
        ];

        return $rules;
    }

    public function mount()
    {
        $this->email = Auth::user()->email ?? '';
    }

    public function exportSelected()
    {
        $this->validate();
        
        $this->emailError = '';
        $this->dateError = '';
        
        if ($this->startDate && $this->endDate && strtotime($this->startDate) > strtotime($this->endDate)) {
            $this->dateError = 'La date de début doit être inférieure ou égale à la date de fin';
            return;
        }

        ReclamationDataJob::dispatch($this->queryReclamation, $this->email, 'document-historique-des-reclamations-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.reclamation.reclamation-excel');
    }
}
