<?php

namespace App\Http\Livewire\Speculation;

use App\Jobs\ExportSpeculationJob;
use Livewire\Component;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class SpeculationExcel extends Component
{
    use LivewireAlert;
    public $email, $querySpeculation;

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
      
        ExportSpeculationJob::dispatch($this->querySpeculation, $this->email, 'document-liste-des-speculations-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
        
    }

    public function render()
    {
        return view('livewire.speculation.speculation-excelspeculation.speculation-excel');
    }
}
