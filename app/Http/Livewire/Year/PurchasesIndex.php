<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;

class PurchasesIndex extends Component
{
    public $year;

    public function render()
    { 
        return view('livewire.year.purchases-index', compact('year'));
    }
}
