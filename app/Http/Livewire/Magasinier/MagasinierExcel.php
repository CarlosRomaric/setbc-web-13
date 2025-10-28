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
    public $userId;
    public $email, $queryMagasinier;
    public $startDate;
    public $endDate;
    public $emailError;
    public $dateError;

    public function mount()
    {
        $this->email = auth()->user()->email;
    }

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

        // Mise à jour des dates dans le queryMagasinier
        $this->queryMagasinier['start_date'] = $this->startDate;
        $this->queryMagasinier['end_date'] = $this->endDate;

        ExportMagasinierJobData::dispatch($this->queryMagasinier, $this->email, 'document-liste-des-magasiniers-'.date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.magasinier.magasinier-excel');
    }
}
