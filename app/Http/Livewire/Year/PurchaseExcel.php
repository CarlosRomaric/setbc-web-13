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

    public function exportSelected()
    {
        //dd($this->queryPurchase);
        PurchaseExportYearDataJob::dispatch($this->queryPurchase, $this->email, 'document-historique-des-achats-' . date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.year.purchase-excel');
    }
}
