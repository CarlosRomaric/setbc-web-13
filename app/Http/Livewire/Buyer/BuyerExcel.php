<?php

namespace App\Http\Livewire\Buyer;

use Livewire\Component;
use App\Jobs\ExportBuyerDataJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

class BuyerExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;

    public $queryBuyer;
    public $email;
    public $startDate;
    public $endDate;
    public $emailError;
    public $dateError;



    protected $listeners = ['refreshList' => 'query'];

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

        // Mise à jour des dates dans le queryBuyer
        $this->queryBuyer['start_date'] = $this->startDate;
        $this->queryBuyer['end_date'] = $this->endDate;

        ExportBuyerDataJob::dispatch($this->queryBuyer, $this->email, 'document-liste-des-acheteurs-' . date('d-m-Y-H-m'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyer par email une fois le fichier prêt');
    }


    public function render()
    {
        return view('livewire.buyer.buyer-excel');
    }
}
