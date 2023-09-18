<?php

namespace App\Http\Livewire\Lot;

use Livewire\Component;

class Index extends Component
{
    public $selectedStatus = 'tout';
   

    public function updatedSelectedStatus($code)
    {
        
        $this->emit('getStatus', $code);
        //$this->resetPage();  
    }

    public function render()
    {
        return view('livewire.lot.index');
    }

}
