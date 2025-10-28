<?php

namespace App\Http\Livewire\Chargement;


use Livewire\Component;

use App\Jobs\ExportChargementDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class ChargementExcel extends ModalComponent
{
    use LivewireAlert;

    public $queryChargement;
    public $email;
    public $startDate;
    public $endDate;
    public $emailError;
    public $dateError;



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

        // Mise à jour des dates dans le queryChargement
        $this->queryChargement['start_date'] = $this->startDate;
        $this->queryChargement['end_date'] = $this->endDate;

        ExportChargementDataJob::dispatch($this->queryChargement, $this->email, 'document-liste-des-chargements-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.chargement.chargement-excel');
    }
}
