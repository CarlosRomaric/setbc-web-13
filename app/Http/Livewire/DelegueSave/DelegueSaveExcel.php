<?php

namespace App\Http\Livewire\DelegueSave;

use App\Models\User;
use Livewire\Component;
use App\Models\DelegueSave;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportDelegueSaveJobData;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Jobs\ExportExcelJob;
use LivewireUI\Modal\ModalComponent;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

class DelegueSaveExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;
    public $queryDelegueSave;
    public $email;
    public $userId;
    public $startDate;
    public $endDate;
    public $emailError;
    public $dateError;



    public function rules()
    {
        $rules = [
            'email' => 'required|email',
        ];

        return $rules;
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

        // Mise à jour des dates dans le queryDelegueSave
        $this->queryDelegueSave['start_date'] = $this->startDate;
        $this->queryDelegueSave['end_date'] = $this->endDate;

        ExportDelegueSaveJobData::dispatch($this->queryDelegueSave, $this->email, 'document-liste-des-délégués-en-attente-de-validation-'.date('d-m-Y-H-i'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }


    public function render()
    {
        return view('livewire.delegue-save.delegue-save-excel');
    }
}
