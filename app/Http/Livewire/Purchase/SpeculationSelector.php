<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;
use App\Models\Speculation;
use Illuminate\Support\Facades\Session;

class SpeculationSelector extends Component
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
        
        // Émettre un événement pour rafraîchir les autres composants
        $this->emit('refreshList');
    }

    public function render()
    {
        $speculations = Speculation::query()
            ->orderBy('speculation_name')
            ->get();

        return view('livewire.purchase.speculation-selector', [
            'speculations' => $speculations
        ]);
    }
}