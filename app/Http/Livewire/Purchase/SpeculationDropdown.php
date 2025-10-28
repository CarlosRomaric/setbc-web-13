<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;
use App\Models\Speculation;
use Illuminate\Support\Facades\Session;

class SpeculationDropdown extends Component
{
    public $selectedSpeculation;

    public function mount()
    {
        $this->selectedSpeculation = session()->get('speculation_id', 'tout');
    }

    public function updatedSelectedSpeculation($value)
    {
        $this->selectedSpeculation = $value;
        session()->put('speculation_id', $value);
        
        // Émettre un événement pour que d'autres composants puissent répondre au changement
        $this->emit('speculationChanged', $value);
    }

    public function render()
    {
        $speculations = Speculation::query()
            ->orderBy('speculation_name')
            ->get();

        return view('livewire.purchase.speculation-dropdown', [
            'speculations' => $speculations
        ]);
    }
}