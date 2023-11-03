<?php

namespace App\Http\Livewire\Rechargement;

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
        return view('livewire.rechargement.dropdown-status-component');
    }
}
