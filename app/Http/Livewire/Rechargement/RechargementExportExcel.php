<?php

namespace App\Http\Livewire\Rechargement;


use Livewire\Component;
use App\Models\Rechargement;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Auth;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportRechargementDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class RechargementExportExcel extends ModalComponent
{
    use LivewireAlert;

    public $selectedStatus;
    public $email, $queryRechargement;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';

    public function __construct()
    {
        parent::__construct();
        $this->selectedStatus = 'tout';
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

    public function getStatus($value){

        $this->selectedStatus = $value;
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

        ExportRechargementDataJob::dispatch($this->queryRechargement, $this->email, 'document-historique-rechargements-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-export-excel');
    }
}
