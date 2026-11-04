<?php

namespace App\Http\Livewire\Chargement;


use Livewire\Component;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

use App\Jobs\ExportChargementDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class ChargementExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;

    public $queryChargement;
    public $email;
    public $startDate = null;
    public $endDate = null;
    public $emailError;
    public $dateError;



    public function rules()
    {
        $rules = [
            'email' => 'required|email',
        ];

        return $rules;
    }

    public function updatedStartDate()
    {
        if ($this->startDate) {
            $start = new \DateTime($this->startDate);
            $end = clone $start;
            $end->modify('+7 days');
            $this->endDate = $end->format('Y-m-d');
        } else {
            $this->endDate = null;
        }
    }

    public function exportSelected()
    {
        // Réinitialiser les erreurs
        $this->emailError = '';
        $this->dateError = '';

        // ⚠️ Adresse nettoyée puis vérifiée AVANT la mise en file : une adresse
        // mal formée ne se révélait qu'à l'envoi du mail, et l'utilisateur ne
        // recevait rien. Explication complète dans Concerns\ValidatesExportEmail.
        if (! $this->emailExportValide()) {
            return;
        }

        // Validation des dates - maintenant obligatoires
        if (empty($this->startDate) || empty($this->endDate)) {
            $this->dateError = 'Veuillez sélectionner une période complète (date de début et date de fin)';
            $this->alert('error', 'Veuillez sélectionner une période complète');
            return;
        }

        // Validation pour s'assurer que la date de début est avant la date de fin
        if ($this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }

        // Mise à jour des dates dans le queryChargement
        $this->queryChargement['start_date'] = $this->startDate;
        $this->queryChargement['end_date'] = $this->endDate;

        ExportChargementDataJob::dispatch($this->queryChargement, $this->email, 'document-liste-des-chargements-'.$this->startDate.'-au-'.$this->endDate, $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.chargement.chargement-excel');
    }
}
