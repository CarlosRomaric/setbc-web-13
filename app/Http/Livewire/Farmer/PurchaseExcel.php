<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;

use Livewire\Component;
use App\Jobs\PurchaseFarmerDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class PurchaseExcel extends ModalComponent
{
    use LivewireAlert;

    public $email, $queryPurchase, $farmer;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    public function mount()
    {
        $this->farmer = Farmer::find($this->queryPurchase['farmer_id']);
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
        
        PurchaseFarmerDataJob::dispatch(
            $this->queryPurchase, 
            $this->email, 
            'document-historique-des-achats-' . $this->farmer->lastname . '-' . $this->farmer->firstname . '-' . date('d-m-Y-H-m'),
            $this->startDate,
            $this->endDate
        );
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        $data = [
            'farmer' => $this->farmer
        ];
        return view('livewire.farmer.purchase-excel', $data);
    }
}
