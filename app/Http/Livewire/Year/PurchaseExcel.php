<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use App\Jobs\PurchaseExportYearDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class PurchaseExcel extends ModalComponent
{

    use LivewireAlert;

    public $selectedStatus;
    public $email, $queryPurchase;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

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
        
        //dd($this->queryPurchase);
        PurchaseExportYearDataJob::dispatch(
            $this->queryPurchase, 
            $this->email, 
            'document-historique-des-achats-' . date('d-m-Y-H-m'),
            $this->startDate,
            $this->endDate
        );
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.year.purchase-excel');
    }
}
