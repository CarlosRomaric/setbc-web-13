<?php

namespace App\Http\Livewire\FarmerPreRegister;

use Livewire\Component;
use App\Jobs\FarmerPreRegisterExcelJob;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class FarmerPreRegisterExcel extends ModalComponent
{
    use LivewireAlert;

    public $email, $queryFarmerPreRegister;
    public $userId;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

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

        // Validation de l'email
        if (empty($this->email)) {
            $this->emailError = 'Veuillez renseigner l\'email';
            $this->alert('error', 'Veuillez renseigner l\'email');
            return;
        }

        // ⚠️ LE FORMAT, ET PAS SEULEMENT LA PRÉSENCE.
        //
        // Le champ est bien « type=email » dans la vue, mais le bouton est un
        // « type=button » avec wire:click : il n'y a AUCUN <form>, donc la
        // validation native du navigateur ne se déclenche jamais. Elle est
        // décorative.
        //
        // Sans ce contrôle, une adresse à laquelle il manque simplement le « @ »
        // (« socowizscoops17gmail.com », relevé en production) traversait tout :
        // la fenêtre se fermait sur « votre fichier vous sera envoyé par email »,
        // le job construisait l'extraction ENTIÈRE, puis mourait sur la dernière
        // ligne, à l'envoi. L'utilisateur n'a jamais rien reçu, ni fichier, ni
        // explication — 34 fois entre octobre 2025 et juillet 2026.
        if (!filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            $this->emailError = 'L\'adresse email n\'est pas valide';
            $this->alert('error', 'L\'adresse email n\'est pas valide');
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

        FarmerPreRegisterExcelJob::dispatch(
            $this->queryFarmerPreRegister,
            $this->email,
            'document-liste-des-producteurs-pré-enregistrés-' . $this->startDate . '-au-' . $this->endDate,
            $this->startDate,
            $this->endDate
        );

        // Close the modal and show success alert
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }

    public function render()
    {
        return view('livewire.farmer-pre-register.farmer-pre-register-excel');
    }
}
