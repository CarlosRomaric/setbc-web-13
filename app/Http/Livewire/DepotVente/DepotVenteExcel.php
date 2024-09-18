<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Year;
use Livewire\Component;
use App\Models\DepotVente;
use App\Models\Speculation;
use App\Jobs\ExportExcelJob;
use App\Jobs\DepotVenteDataJob;
use App\Jobs\DepotVenteExcelJob;
use App\Jobs\ExportFileExcelJob;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;

class DepotVenteExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryDepotVente;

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

         DepotVenteDataJob::dispatch($this->queryDepotVente, $this->email, 'document-depot-vente-'.date('d-m-Y-H-m'));
         $this->closeModal();
         $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
        
    }


    public function render()
    {
        return view('livewire.depot-vente.depot-vente-excel');
    }
}
