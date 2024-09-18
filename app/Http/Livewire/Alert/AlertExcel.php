<?php

namespace App\Http\Livewire\Alert;

use Livewire\Component;
use App\Jobs\ExportAlertDataJob;
use LivewireUI\Modal\ModalComponent;
use App\Jobs\ExportChargementDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class AlertExcel extends ModalComponent
{
    use LivewireAlert;

    public $queryAlert;
    public $email;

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
        ExportAlertDataJob::dispatch($this->queryAlert, $this->email, 'document-liste-des-alertes-demandes-scelles'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');

    }

    public function render()
    {
        return view('livewire.alert.alert-excel');
    }
}
