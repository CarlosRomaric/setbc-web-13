<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;

use Livewire\Component;
use App\Jobs\PurchaseFarmerDataJob;
use Illuminate\Support\Facades\Validator;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class PurchaseExcel extends ModalComponent
{
    use LivewireAlert;

    public $email, $queryPurchase, $farmer;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    public function mount()
    {
        $this->farmer = Farmer::find($this->queryPurchase['farmer_id']);
    }

    public function updatedStartDate()
    {
        if ($this->startDate) {
            $start = new \DateTime($this->startDate);
            $end = clone $start;
            $end->modify('+7 days');
            $this->endDate = $end->format('Y-m-d');
        } else {
            $this->endDate = null;
        }
    }

    public function exportSelected()
    {
        // Réinitialiser les erreurs
        $this->emailError = '';
        $this->dateError = '';

        // Les espaces d'un copier-coller sont retirés : c'est l'adresse NETTOYÉE
        // qui partira dans le job.
        $this->email = trim((string) $this->email);

        // ⚠️ Format vérifié AVANT la mise en file : une adresse fautive ne se
        // révélait qu'à l'envoi du mail, et l'utilisateur ne recevait rien.
        // Explication complète dans Purchase\PurchaseExcel::exportSelected().
        if (Validator::make(['email' => $this->email], ['email' => 'required|email:rfc,filter'])->fails()) {
            $this->emailError = 'Veuillez renseigner une adresse email valide';
            $this->alert('error', $this->emailError);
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

        PurchaseFarmerDataJob::dispatch(
            $this->queryPurchase,
            $this->email,
            'document-historique-des-achats-' . $this->farmer->lastname . '-' . $this->farmer->firstname . '-' . date('d-m-Y-H-i'),
            $this->startDate,
            $this->endDate
        );
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        $data = [
            'farmer' => $this->farmer
        ];
        return view('livewire.farmer.purchase-excel', $data);
    }
}
