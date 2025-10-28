<?php

namespace App\Http\Livewire\Pisteur;

use Livewire\Component;
use App\Jobs\PisteurDataJob;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Auth;

class PisteurExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryPisteur;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';
    public $year;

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

        $this->emailError = '';
        $this->dateError = '';

        if ($this->startDate && $this->endDate && strtotime($this->startDate) > strtotime($this->endDate)) {
            $this->dateError = 'La date de début doit être inférieure ou égale à la date de fin';
            return;
        }

        PisteurDataJob::dispatch($this->queryPisteur, $this->email, 'document-liste-des-pisteurs-' . date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours, l vous sera envoyer par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.pisteur.pisteur-excel');
    }
}
