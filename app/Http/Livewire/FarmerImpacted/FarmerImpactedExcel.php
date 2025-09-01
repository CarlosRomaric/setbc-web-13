<?php

namespace App\Http\Livewire\FarmerImpacted;

use Livewire\Component;
use App\Jobs\FarmerImpactedExcelJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class FarmerImpactedExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $userId, $yearId;
    public $rules = [
        'email' => 'required|email',
    ];

    public function exportSelected()
    {
        $this->validate();

        $this->userId = auth()->user()->id;

        // Dispatch the job to export the farmer impacted data
        FarmerImpactedExcelJob::dispatch($this->userId, $this->email, $this->yearId, 'document-liste-des-producteurs-impactés-' . date('d-m-Y-H-m'));

        // Close the modal and show success alert
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.farmer-impacted.farmer-impacted-excel');
    }
}
