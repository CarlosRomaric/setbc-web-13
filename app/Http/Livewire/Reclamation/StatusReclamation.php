<?php

namespace App\Http\Livewire\Reclamation;

use Livewire\Component;
use App\Models\Reclamation;

class StatusReclamation extends Component
{

    public $reclamationId;
    public $status;

    public function mount($reclamationId, $status)
    {
        $reclamation = Reclamation::where('id', '=', $reclamationId)->first();
        $this->reclamationId = $reclamationId;
        $this->status = $status;
    }

    public function render()
    {
        return view('livewire.reclamation.status-reclamation');
    }
}
