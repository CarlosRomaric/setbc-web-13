<?php

namespace App\Http\Livewire\PaiementFailed;

use App\Models\PaiementFailed;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class Show extends ModalComponent
{
    use LivewireAlert;

    public $paiementFailed;

    public function mount(PaiementFailed $paiementFailed)
    {
        $this->paiementFailed = $paiementFailed;
    }

    public function render()
    {
        return view('livewire.paiement-failed.show');
    }
}
