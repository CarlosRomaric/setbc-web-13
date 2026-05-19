<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;

class OldYear extends Component
{
    public $activeTab = 'dashbord';
    public $genotype;
    public $year;

    public function setActiveTab($tab)
    {
        $this->activeTab = $tab;
    }

    public function update()
    {

    }
    public function render()
    {
        return view('livewire.year.old-year');
    }
}
