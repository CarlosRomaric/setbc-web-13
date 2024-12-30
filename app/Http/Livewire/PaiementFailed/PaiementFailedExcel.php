<?php

namespace App\Http\Livewire\PaiementFailed;

use App\Models\User;
use Livewire\Component;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\Auth;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportPaiementFailedDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PaiementFailedExcel extends ModalComponent
{
    use LivewireAlert;
    public $email;
    public $userId;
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
        $this->userId = auth()->user()->id;
        ExportPaiementFailedDataJob::dispatch($this->userId ,$this->email, 'document-liste-des-paiements-attente-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
       
    }


    public function render()
    {
        return view('livewire.paiement-failed.paiement-failed-excel');
    }
}
