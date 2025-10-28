<?php

namespace App\Http\Livewire\FarmerPreRegister;

use Livewire\Component;
use App\Jobs\FarmerPreRegisterExcelJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class FarmerPreRegisterExcel extends ModalComponent
{
    use LivewireAlert;
    
    public $email, $queryFarmerPreRegister;
    public $userId;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    public function mount()
    {
        $this->email = auth()->user()->email;
    }

    public function rules()
    {
        return [
            'email' => 'required|email',
        ];
    }

    public function exportSelected()
    {
        // Réinitialiser les erreurs
        $this->emailError = '';
        $this->dateError = '';
        
        // Validation de l'email
        if (empty($this->email)) {
            $this->emailError = 'Veuillez renseigner l\'email';
            $this->alert('error', 'Veuillez renseigner l\'email');
            return;
        }
        
        // Validation des dates
        if ($this->startDate && $this->endDate && $this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }
        
        FarmerPreRegisterExcelJob::dispatch(
            $this->queryFarmerPreRegister, 
            $this->email, 
            'document-liste-des-agriculteurs-pré-enregistrés-' . date('d-m-Y-H-m'),
            $this->startDate,
            $this->endDate
        );
        
        // Close the modal and show success alert
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.farmer-pre-register.farmer-pre-register-excel');
    }
}