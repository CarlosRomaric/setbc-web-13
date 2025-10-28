<?php

namespace App\Http\Livewire\FarmerImpacted;

use Livewire\Component;
use App\Jobs\FarmerImpactedExcelJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class FarmerImpactedExcel extends ModalComponent
{
    use LivewireAlert;
    
    public $email, $queryFarmerImpacted;
    public $userId;
    public $yearId;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    public function mount()
    {
        $this->email = auth()->user()->email;
    }

    public $rules = [
        'email' => 'required|email',
    ];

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
        
        $this->userId = auth()->user()->id;
        $this->yearId = $this->queryFarmerImpacted['yearId'];

        // Dispatch the job to export the farmer impacted data
        FarmerImpactedExcelJob::dispatch(
            $this->queryFarmerImpacted, 
            $this->email, 
            $this->yearId, 
            'document-liste-des-producteurs-impactés-' . date('d-m-Y-H-m'),
            $this->startDate,
            $this->endDate
        );

        // Close the modal and show success alert
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.farmer-impacted.farmer-impacted-excel');
    }
}