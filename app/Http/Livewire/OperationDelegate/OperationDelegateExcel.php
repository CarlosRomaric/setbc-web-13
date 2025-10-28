<?php

namespace App\Http\Livewire\OperationDelegate;

use Livewire\Component;
use App\Jobs\ExportExcelJob;
use App\Models\OperationsDelegate;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Jobs\ExportOperationDelegateDataJob;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class OperationDelegateExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryOperationDelegates;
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

        // Mise à jour des dates dans le queryOperationDelegates
        $this->queryOperationDelegates['start_date'] = $this->startDate;
        $this->queryOperationDelegates['end_date'] = $this->endDate;

        ExportOperationDelegateDataJob::dispatch($this->queryOperationDelegates, $this->email, 'document-liste-des-opérations-débit-crédit-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.operation-delegate.operation-delegate-excel');
    }
}
