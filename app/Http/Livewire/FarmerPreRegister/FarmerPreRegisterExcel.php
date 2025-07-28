<?php

namespace App\Http\Livewire\FarmerPreRegister;

use Livewire\Component;
use App\Jobs\FarmerPreRegisterExcelJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class FarmerPreRegisterExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $userId;


    public function rules()
    {
        return [
            'email' => 'required|email',
        ];
    }

    public function exportSelected()
    {
        $this->validate();

        $this->userId = auth()->user()->id;

        // Dispatch the job to export the farmer pre-register data
        FarmerPreRegisterExcelJob::dispatch($this->userId, $this->email, 'document-liste-des-agriculteurs-pré-enregistrés-' . date('d-m-Y-H-m'));

        // Close the modal and show success alert
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.farmer-pre-register.farmer-pre-register-excel');
    }
}
