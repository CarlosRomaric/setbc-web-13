<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditLot extends ModalComponent
{
    use LivewireAlert;

    public $lot;

    public function mount(Lot $lot)
    {
        $this->lot = $lot;
    }

    public function update()
    {
       
    }

    public function render()
    {
        return view('livewire.lot.edit-lot');
    }

}
