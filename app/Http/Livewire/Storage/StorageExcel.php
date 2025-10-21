<?php

namespace App\Http\Livewire\Storage;

use App\Models\Year;
use App\Models\Storage;
use Livewire\Component;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportStorageDataJob;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Auth;

class StorageExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryStorage;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';
    
    public function rules()
    {
        $rules = [
          'email' => 'required|email',
          'startDate' => 'nullable|date',
          'endDate' => 'nullable|date',
        ];

        return $rules;
    }

    public function mount()
    {
        $this->email = Auth::user()->email ?? '';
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

        ExportStorageDataJob::dispatch($this->queryStorage, $this->email, 'document-liste-magasins-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.storage.storage-excel');
    }
}