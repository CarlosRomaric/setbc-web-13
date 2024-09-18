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

class StorageExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryStorage;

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
       
        ExportStorageDataJob::dispatch($this->queryStorage, $this->email, 'document-liste-magasins-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
       
        //return Excel::download(new ExportExcel($data), 'document-liste-magasins-'.date('d-m-Y-H-i-s').'.xlsx');
    }



    public function render()
    {
        return view('livewire.storage.storage-excel');
    }
}
