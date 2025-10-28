<?php

namespace App\Http\Livewire\Delegue;

use App\Models\User;
use App\Models\Year;
use Livewire\Component;
use App\Models\Speculation;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportExcel\DelegueExcelJob;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;


class DelegueExcel extends ModalComponent
{
    use LivewireAlert;
    public $queryDelegue;
    public $email;
    public $userId;
    public $year;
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

        // Mise à jour des dates dans le queryDelegue
        $this->queryDelegue['start_date'] = $this->startDate;
        $this->queryDelegue['end_date'] = $this->endDate;

        $userId = auth()->user()->id;
        
        DelegueExcelJob::dispatch($this->queryDelegue, $this->email, 'document-liste-des-délégués-'.date('d-m-Y-H-m'), session()->get('year_id'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt.');
    }
    

    public function render()
    {
        return view('livewire.delegue.delegue-excel');
    }
}
