<?php

namespace App\Http\Livewire\Lot;

use App\Models\Purchase;
use Livewire\Component;
use App\Models\PurchaseItem;
use LivewireUI\Modal\ModalComponent;

class PurchaseSealedUsed extends ModalComponent
{

    public $purchaseItem;
    
    public function mount(PurchaseItem $purchaseItem){
       $this->purchaseItem = $purchaseItem;
    }  


    public function save(){

    }

    public function render()
    {
        
        return view('livewire.lot.purchase-sealed-used');
    }
}
