<?php

namespace App\Http\Livewire\Rechargement;

use Livewire\Component;
use App\Jobs\ExportRechargementPosDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class RechargementPosExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryRechargementPos;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';



    public function rules()
    {
        $rules = [
            'email' => 'required|email',
        ];

        if ($this->startDate || $this->endDate) {
            $rules['startDate'] = 'nullable|date|before_or_equal:endDate';
            $rules['endDate'] = 'nullable|date|after_or_equal:startDate';
        }

        return $rules;
    }

    public function exportSelected()
    {
        // Réinitialiser les messages d'erreur
        $this->emailError = '';
        $this->dateError = '';

        // Validation de l'email
        $validatedData = $this->validate();

        // Validation des dates si elles sont fournies
        if ($this->startDate && $this->endDate && strtotime($this->startDate) > strtotime($this->endDate)) {
            $this->addError('startDate', 'La date de début doit être antérieure ou égale à la date de fin.');
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin.';
            return;
        }

        // Mettre à jour les dates dans la requête si elles sont valides
        $this->queryRechargementPos['start_date'] = $this->startDate;
        $this->queryRechargementPos['end_date'] = $this->endDate;

        ExportRechargementPosDataJob::dispatch($this->queryRechargementPos, $this->email, 'document-historique-des-rechargements-pos'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-pos-excel');
    }
}
