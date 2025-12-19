<?php

namespace App\Http\Livewire\ChargementItem;

use Livewire\Component;
use App\Models\ChargementItem;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportChargementItemDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;

class ChargementItemExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryChargementItem;
    public $referenceChargement;
    public $startDate = null;
    public $endDate = null;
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

        // Validation de l'email
        if (empty($this->email)) {
            $this->emailError = 'Veuillez renseigner l\'email';
            $this->alert('error', 'Veuillez renseigner l\'email');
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

        // Mise à jour des dates dans le queryChargementItem
        $this->queryChargementItem['start_date'] = $this->startDate;
        $this->queryChargementItem['end_date'] = $this->endDate;

        ExportChargementItemDataJob ::dispatch($this->queryChargementItem, $this->email, 'document-liste-des-éléments-du-chargement-'.$this->referenceChargement.'-'.$this->startDate.'-au-'.$this->endDate, $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.chargement-item.chargement-item-excel');
    }
}
