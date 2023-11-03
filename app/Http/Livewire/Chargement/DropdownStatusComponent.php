<?php

namespace App\Http\Livewire\Chargement;

use Livewire\Component;

class DropdownStatusComponent extends Component
{   
    public $selectedStatus;

    public function updatedSelectedStatus($value){
        $this->selectedStatus = $value;
        $this->emit('getStatus', $value);
    }
    
    public function render()
    {
        return view('livewire.chargement.dropdown-status-component');
    }
}
