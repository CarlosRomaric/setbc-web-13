<?php

namespace App\Http\Livewire\Alert;

use Livewire\Component;
use App\Jobs\ExportAlertActivationDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class AlertActivationExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryAlertActivation;

    public function rules()
    {
       $rules = [
            'email' => 'required|email',
        ];

        return $rules;
    }

    public function exportSelected()
    {
        $this->validate();
        ExportAlertActivationDataJob::dispatch($this->queryAlertActivation, $this->email, 'document-liste-des-alertes-activations-'.date('d-m-Y-H-m'));
        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.alert.alert-activation-excel');
    }
}
