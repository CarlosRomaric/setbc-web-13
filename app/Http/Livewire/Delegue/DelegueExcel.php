<?php

namespace App\Http\Livewire\Delegue;

use App\Models\User;
use App\Models\Year;
use Livewire\Component;
use App\Models\Speculation;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportExcel\DelegueExcelJob;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class DelegueExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryDelegue;
    public $year;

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

        
        DelegueExcelJob::dispatch($this->queryDelegue, $this->email, $userId, 'document-liste-des-délégués-'.date('d-m-Y-H-m'), session()->get('year_id'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours, l vous sera envoyer par email une fois le fichier prêt.');

    }
    

    public function render()
    {
        return view('livewire.delegue.delegue-excel');
    }
}
