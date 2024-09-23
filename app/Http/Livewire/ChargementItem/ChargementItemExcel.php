<?php

namespace App\Http\Livewire\ChargementItem;

use Livewire\Component;
use App\Models\ChargementItem;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportChargementItemDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;

class ChargementItemExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryChargementItem;

    public $referenceChargement;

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
        ExportChargementItemDataJob ::dispatch($this->queryChargementItem, $this->email, 'document-liste-des-éléments-du-chargement-'.$this->referenceChargement.date('d-m-Y-H-m'));
        $this->closeModal();
    }


    public function render()
    {
        return view('livewire.chargement-item.chargement-item-excel');
    }
}
