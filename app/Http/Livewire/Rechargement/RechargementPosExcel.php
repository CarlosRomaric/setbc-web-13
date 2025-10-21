<?php

namespace App\Http\Livewire\Rechargement;

use Livewire\Component;
use App\Jobs\ExportExcelJob;
use App\Jobs\ExportRechargementPosDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class RechargementPosExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryRechargementPos;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';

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
       
        ExportRechargementPosDataJob::dispatch($this->queryRechargementPos, $this->email, 'document-historique-des-rechargements-pos'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-pos-excel');
    }
}
