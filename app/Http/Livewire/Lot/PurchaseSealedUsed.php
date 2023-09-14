<?php

namespace App\Http\Livewire\Lot;

use Livewire\Component;
use App\Models\PurchaseItem;
use LivewireUI\Modal\ModalComponent;

class PurchaseSealedUsed extends ModalComponent
{
    public $code;
    public $purchaseItems;
    
    public function mount($code){
        $this->code = $code;
        $this->purchaseItems = PurchaseItem::where('code','=',$this->code)->orderBy('created_at')->get();
    }


    public function save(){

    }

    public function render()
    {
        return view('livewire.lot.purchase-sealed-used');
    }
}
