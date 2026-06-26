<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Year;
use Livewire\Component;

class DropdownYearComponent extends Component
{
    public $selectedYear = 'tout';
    public $years = [];

    public function mount()
    {
        $this->years = Year::orderByDesc('year')->get(['id', 'name']);
    }

    public function updatedSelectedYear($value)
    {
        $this->selectedYear = $value;
        $this->emit('getYear', $value);
    }

    public function render()
    {
        return view('livewire.chargement.dropdown-year-component');
    }
}
