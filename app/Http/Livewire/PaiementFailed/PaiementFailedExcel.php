<?php

namespace App\Http\Livewire\PaiementFailed;

use App\Models\User;
use Livewire\Component;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\Auth;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportPaiementFailedDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

class PaiementFailedExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;
    public $email, $queryPaiementFailed;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';


    public function updatedStartDate()
    {
        $this->dispatchBrowserEvent('date-loading');

        if ($this->startDate) {
            $start = new \DateTime($this->startDate);
            $end = clone $start;
            $end->modify('+7 days');
            $this->endDate = $end->format('Y-m-d');
        } else {
            $this->endDate = null;
        }

        $this->dispatchBrowserEvent('date-loaded');
    }



    public function rules()
    {
        return [
            'email' => 'required|email',
        ];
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

        ExportPaiementFailedDataJob::dispatch(
            $this->queryPaiementFailed,
            $this->email,
            'document-liste-des-paiements-attente-'.$this->startDate.'-au-'.$this->endDate.'.xlsx',
            $this->startDate,
            $this->endDate
        );
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.paiement-failed.paiement-failed-excel');
    }
}
