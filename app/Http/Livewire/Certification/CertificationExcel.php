<?php

namespace App\Http\Livewire\Certification;

use App\Jobs\ExportCertificationDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

use Livewire\Component;

class CertificationExcel extends ModalComponent
{
    use LivewireAlert;

    public $queryCertification;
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
        
        ExportCertificationDataJob::dispatch($this->queryCertification, $this->email, 'document-liste-des-certifications-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');

    }


    public function render()
    {
        return view('livewire.certification.certification-excel');
    }
}
