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
use App\Http\Livewire\Concerns\ValidatesExportEmail;


class DelegueExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;
    public $queryDelegue;
    public $email;
    public $userId;
    public $year;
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

        // Mise à jour des dates dans le queryDelegue
        $this->queryDelegue['start_date'] = $this->startDate;
        $this->queryDelegue['end_date'] = $this->endDate;

        DelegueExcelJob::dispatch($this->queryDelegue, $this->email, 'document-liste-des-délégués-'.date('d-m-Y-H-i'), session()->get('year_id'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }


    public function render()
    {
        return view('livewire.delegue.delegue-excel');
    }
}
