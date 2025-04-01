<?php

namespace App\Http\Livewire\PaiementFailed;

use App\Models\PaiementFailed;
use App\Models\Purchase;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class Show extends ModalComponent
{
    use LivewireAlert;

    public $paiementFailed;

    public function mount($paiementFailed)
    {
        $purchase = Purchase::find($paiementFailed);

        $this->paiementFailed = $purchase->paiementFaileds->first();
    }

    public function render()
    {
        return view('livewire.paiement-failed.show');
    }
}
