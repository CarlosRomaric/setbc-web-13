<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;

class Dashboard extends Component
{
    public $year;
    
    public function render()
    {
        return view('livewire.year.dashboard');
    }
}
