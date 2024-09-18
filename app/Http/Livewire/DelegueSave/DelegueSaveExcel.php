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
    public $email, $queryDelegueSave;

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
     
        ExportDelegueSaveJobData::dispatch($this->queryDelegueSave, $this->email, 'document-liste-des-délégués-en-attente-de-validation-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours, l vous sera envoyer par email une fois le fichier prêt.');
       
    }

   
    public function render()
    {
        return view('livewire.delegue-save.delegue-save-excel');
    }
}
