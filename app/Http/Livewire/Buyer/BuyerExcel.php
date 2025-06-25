<?php

namespace App\Http\Livewire\Buyer;

use Livewire\Component;
use App\Jobs\ExportBuyerDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class BuyerExcel extends ModalComponent
{
    use LivewireAlert;

    public $queryBuyer;
    public $email;

    protected $listeners = ['refreshList' => 'query'];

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

        ExportBuyerDataJob::dispatch($this->queryBuyer, $this->email, 'document-liste-des-acheteurs-' . date('d-m-Y-H-m'));

        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.buyer.buyer-excel');
    }
}
