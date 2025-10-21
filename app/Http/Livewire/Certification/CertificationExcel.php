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
    public $startDate;
    public $endDate;
    public $emailError;
    public $dateError;

    public function mount()
    {
        $this->email = auth()->user()->email;
    }

    public function rules()
    {
        $rules = [
            'email' => 'required|email',
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date',
        ];

        return $rules;
    }

    public function exportSelected()
    {
        $this->validate();
        
        // Validation des dates
        if ($this->startDate && $this->endDate && strtotime($this->startDate) > strtotime($this->endDate)) {
            $this->dateError = "La date de début ne peut pas être postérieure à la date de fin.";
            return;
        }
        
        if ($this->startDate && !$this->endDate) {
            $this->dateError = "Veuillez spécifier la date de fin.";
            return;
        }
        
        if (!$this->startDate && $this->endDate) {
            $this->dateError = "Veuillez spécifier la date de début.";
            return;
        }

        // Mise à jour des dates dans le queryCertification
        $this->queryCertification['start_date'] = $this->startDate;
        $this->queryCertification['end_date'] = $this->endDate;

        ExportCertificationDataJob::dispatch($this->queryCertification, $this->email, 'document-liste-des-certifications-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.certification.certification-excel');
    }
}
