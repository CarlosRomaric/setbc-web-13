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

class PaiementFailedExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryPaiementFailed;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    public function mount()
    {
        $this->email = auth()->user()->email;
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

        // Validation de l'email
        if (empty($this->email)) {
            $this->emailError = 'Veuillez renseigner l\'email';
            $this->alert('error', 'Veuillez renseigner l\'email');
            return;
        }

        // Validation des dates
        if ($this->startDate && $this->endDate && $this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }

        ExportPaiementFailedDataJob::dispatch(
            $this->queryPaiementFailed,
            $this->email,
            'document-liste-des-paiements-attente-' . date('d-m-Y-H-m'),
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
