<?php

namespace App\Http\Livewire\ChargementItem;

use Livewire\Component;

class Index extends Component
{
    public $referenceChargement;

    public function render()
    {
       return view('livewire.chargement-item.index');
    }
    
}
