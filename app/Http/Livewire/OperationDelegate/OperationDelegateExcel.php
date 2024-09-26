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
    
    public function rules()
    {
        $rules = [
            'email' => 'required|email',
        ];

        return $rules;
    }


    public function exportSelected()
    {
        $this->validate();
     
        ExportOperationDelegateDataJob::dispatch($this->queryOperationDelegates, $this->email, 'document-liste-des-opérations-débit-crédit-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.operation-delegate.operation-delegate-excel');
    }
}
