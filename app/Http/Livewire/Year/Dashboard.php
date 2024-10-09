<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;

class Dashboard extends Component
{
    public $year;
    
    public function render()
    {
        
        return view('livewire.year.dashboard',['data'=>$this->formatData()]);
    }

    public function formatData(){
        return [
            'no_sync'=>0,
            'agribusiness_solde'=>0,
            'solde_delegue'=>0
        ];
    }
}
