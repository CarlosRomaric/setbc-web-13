<?php

namespace App\Http\Livewire\FarmerPreRegister;

use App\Models\Farmer;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;

class FarmerPreRegisterShow extends ModalComponent
{
    public $farmer, $farmerId;

    public function mount()
    {
        $this->farmer = Farmer::find($this->farmerId);
    }

    public function render()
    {
        return view('livewire.farmer-pre-register.farmer-pre-register-show');
    }
}
