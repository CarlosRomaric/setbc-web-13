<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;

class DropdownTypePurchase extends Component
{
    public $selectedTypePurchase;

    public function mount()
    {
        $this->selectedTypePurchase = 'TOUT';
    }

    public function updatedSelectedTypePurchase($value){
        $this->selectedTypePurchase = $value;
        $this->emit('getTypePurchase', $value);
    }

    public function render()
    {
        return view('livewire.purchase.dropdown-type-purchase');
    }
}
