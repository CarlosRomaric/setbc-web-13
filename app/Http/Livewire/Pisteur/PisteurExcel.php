<?php

namespace App\Http\Livewire\Pisteur;

use Livewire\Component;
use App\Jobs\PisteurDataJob;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PisteurExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $userId;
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


        PisteurDataJob::dispatch($userId, $this->email, 'document-liste-des-pisteurs-' . date('d-m-Y-H-m'), session()->get('year_id'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours, l vous sera envoyer par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.pisteur.pisteur-excel');
    }
}
