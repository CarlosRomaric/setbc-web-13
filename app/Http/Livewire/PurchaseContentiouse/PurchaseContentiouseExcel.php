<?php

namespace App\Http\Livewire\PurchaseContentiouse;

use Livewire\Component;
use App\Jobs\ExportPurchaseContentiouseDataJob;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Auth;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class PurchaseContentiouseExcel extends ModalComponent
{
    use LivewireAlert;
    
    public $email, $queryPurchaseContentiouse;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';

    public function rules()
    {
        return [
            'email' => 'required|email',
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date',
        ];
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

        ExportPurchaseContentiouseDataJob::dispatch($this->queryPurchaseContentiouse, $this->email, 'document-achats-contentieux-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.purchase-contentiouse.purchase-contentiouse-excel');
    }
}