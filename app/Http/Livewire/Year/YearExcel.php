<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use Livewire\Component;
use App\Jobs\ExportYearDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class YearExcel extends ModalComponent
{
    use LivewireAlert;

    public $queryYear;
    public $email;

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
        $userId = auth()->user()->id;
        ExportYearDataJob::dispatch($this->queryYear, $this->email, 'document-liste-des-campagnes-'.date('d-m-Y-H-m'), $userId);
       
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
        
    }

    public function render()
    {
        return view('livewire.year.year-excel');
    }
}
