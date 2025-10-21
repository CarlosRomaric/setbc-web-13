<?php

namespace App\Http\Livewire\DelegueSave;

use App\Models\User;
use Livewire\Component;
use App\Models\DelegueSave;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportDelegueSaveJobData;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Jobs\ExportExcelJob;
use LivewireUI\Modal\ModalComponent;

class DelegueSaveExcel extends ModalComponent
{
    use LivewireAlert;
    public $queryDelegueSave;
    public $email;
    public $userId;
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

        // Mise à jour des dates dans le queryDelegueSave
        $this->queryDelegueSave['start_date'] = $this->startDate;
        $this->queryDelegueSave['end_date'] = $this->endDate;

        ExportDelegueSaveJobData::dispatch($this->queryDelegueSave, $this->email, 'document-liste-des-délégués-en-attente-de-validation-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt.');
    }

   
    public function render()
    {
        return view('livewire.delegue-save.delegue-save-excel');
    }
}
