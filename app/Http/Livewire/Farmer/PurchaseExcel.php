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

    public function mount()
    {
        $this->farmer = Farmer::find($this->queryPurchase['farmer_id']);
    }

    public function exportSelected()
    {
        PurchaseFarmerDataJob::dispatch($this->queryPurchase, $this->email, 'document-historique-des-achats-' . $this->farmer->lastname . '-' . $this->farmer->firstname . '-' . date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        $data = [
            'farmer' => $this->farmer
        ];
        return view('livewire.farmer.purchase-excel', $data);
    }
}
