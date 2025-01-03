<?php

namespace App\Http\Livewire\Agribusiness;

use Livewire\Component;

class Index extends Component
{
    public $delegationCoop;
    public function render()
    {
        return view('livewire.agribusiness.index');
    }
}
