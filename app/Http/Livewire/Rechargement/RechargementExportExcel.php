<?php

namespace App\Http\Livewire\Rechargement;


use Livewire\Component;
use App\Models\Rechargement;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Auth;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportRechargementDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

class RechargementExportExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;

    public $selectedStatus;
    public $email, $queryRechargement;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';

    public function __construct()
    {
        parent::__construct();
        $this->selectedStatus = 'tout';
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

    public function getStatus($value){

        $this->selectedStatus = $value;
    }





    public function exportSelected()
    {
        // Réinitialiser les erreurs
        $this->emailError = '';
        $this->dateError = '';

        // ⚠️ Adresse nettoyée puis vérifiée AVANT la mise en file : une adresse
        // mal formée ne se révélait qu'à l'envoi du mail, et l'utilisateur ne
        // recevait rien. Explication complète dans Concerns\ValidatesExportEmail.
        if (! $this->emailExportValide()) {
            return;
        }

        // Validation des dates - maintenant obligatoires
        if (empty($this->startDate) || empty($this->endDate)) {
            $this->dateError = 'Veuillez sélectionner une période complète (date de début et date de fin)';
            $this->alert('error', 'Veuillez sélectionner une période complète');
            return;
        }

        // Validation pour s'assurer que la date de début est avant la date de fin
        if ($this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }

        ExportRechargementDataJob::dispatch($this->queryRechargement, $this->email, 'document-historique-rechargements-'.date('d-m-Y-H-i'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-export-excel');
    }
}
