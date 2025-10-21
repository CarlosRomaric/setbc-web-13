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
    public $startDate;
    public $endDate;
    public $emailError;
    public $dateError;



    protected $listeners = ['refreshList' => 'query'];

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

        // Mise à jour des dates dans le queryBuyer
        $this->queryBuyer['start_date'] = $this->startDate;
        $this->queryBuyer['end_date'] = $this->endDate;

        ExportBuyerDataJob::dispatch($this->queryBuyer, $this->email, 'document-liste-des-acheteurs-' . date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.buyer.buyer-excel');
    }
}
