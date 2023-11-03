<?php

namespace App\Http\Livewire\PaiementFailed;

use Livewire\Component;

class DropdownPayementMethod extends Component
{
    public $selectedPayementMethod;

    public function updatedSelectedPayementMethod($value){
        $this->selectedPayementMethod = $value;
        $this->emit('getStatus', $value);
    }

    public function render()
    {
        return view('livewire.paiement-failed.dropdown-payement-method');
    }
}
