<?php

namespace App\Http\Livewire\AgribusinessSign;

use Livewire\Component;
use Illuminate\Support\Facades\Bus;
use LivewireUI\Modal\ModalComponent;
use App\Jobs\ExportAgribusinessSignDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class AgribusinessSignExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryAgribusinessSign;
    public $userId;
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

        $this->userId = $this->queryAgribusinessSign['userId'] ?? null;

        ExportAgribusinessSignDataJob::dispatch(
            $this->queryAgribusinessSign,
            $this->email,
            'document-liste-des-cooperatives-en-attente-' . date('d-m-Y-H-m'),
            $this->startDate,
            $this->endDate
        );
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.agribusiness-sign.agribusiness-sign-excel');
    }
}
