<?php

namespace App\Http\Livewire\PaiementFailed;

use Livewire\Component;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\Auth;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportPaiementFailedDataJob;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class PaiementFailedExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryPaiementFailed;
    public $selectedPayementMethod;

        public function __construct()
    {
        parent::__construct();
        $this->selectedPayementMethod = 'tout';
    }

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

        
       
        ExportPaiementFailedDataJob::dispatch($this->queryPaiementFailed, $this->email, 'document-liste-des-paiements-attente-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
       
    }


    public function render()
    {
        return view('livewire.paiement-failed.paiement-failed-excel');
    }
}
