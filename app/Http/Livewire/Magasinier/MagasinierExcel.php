<?php

namespace App\Http\Livewire\Magasinier;

use App\Models\User;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportMagasinierJobData;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use LivewireUI\Modal\ModalComponent;

class MagasinierExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryMagasinier;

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
        ExportMagasinierJobData::dispatch($this->queryMagasinier, $this->email, 'document-liste-des-magasiniers-'.date('d-m-Y-H-m'), $userId);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.magasinier.magasinier-excel');
    }
}
