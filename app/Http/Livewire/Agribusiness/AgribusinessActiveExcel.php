<?php

namespace App\Http\Livewire\Agribusiness;

use LivewireUI\Modal\ModalComponent;
use App\Jobs\ExportActiveAgribusinessDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

class AgribusinessActiveExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;

    public $email, $queryCooperative;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    public function rules()
    {
        return [
            'email' => 'required|email',
        ];
    }

    public function exportSelected()
    {
        $this->emailError = '';
        $this->dateError = '';

        // ⚠️ Adresse nettoyée puis vérifiée AVANT la mise en file : une adresse
        // mal formée ne se révélait qu'à l'envoi du mail, et l'utilisateur ne
        // recevait rien. Explication complète dans Concerns\ValidatesExportEmail.
        if (! $this->emailExportValide()) {
            return;
        }

        if (empty($this->startDate) || empty($this->endDate)) {
            $this->dateError = 'Veuillez sélectionner une période complète (date de début et date de fin)';
            $this->alert('error', 'Veuillez sélectionner une période complète');
            return;
        }

        if ($this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }

        ExportActiveAgribusinessDataJob::dispatch(
            $this->queryCooperative,
            $this->email,
            'document-cooperatives-actives-' . date('d-m-Y-H-i'),
            $this->startDate,
            $this->endDate
        );

        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.agribusiness.agribusiness-active-excel');
    }
}
