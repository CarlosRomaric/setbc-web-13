<?php

namespace App\Http\Livewire\Delegue;

use App\Models\User;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class StatusDelegue extends ModalComponent
{
    use LivewireAlert;

    public $delegueId, $status, $soldeDelegue, $delegueName;

    protected $listeners = ['setStatusDelegue' => 'setStatus'];

    public static function modalMaxWidth(): string
    {
        return 'sm';
    }

    public function mount($delegueId, $status)
    {
        $this->delegueId = $delegueId;
        $this->status = $status;

        // Récupérer les informations du délégué
        $delegue = User::find($delegueId);
        if ($delegue) {
            $this->delegueName = $delegue->name; // Utilise l'attribut name du modèle User

            // Récupérer le solde du délégué si possible
            $solde = $delegue->getSoldeByUser();
            if ($solde && isset($solde->object) && is_array($solde->object)) {
                foreach ($solde->object as $account) {
                    if (isset($account->username) && $account->username === $delegue->username_panelys) {
                        $this->soldeDelegue = $account->balance ?? 0;
                        break;
                    }
                }
            }
        }
    }

    public function setStatus($delegueId, $status)
    {
        $this->delegueId = $delegueId;
        $this->status = $status;

        // Récupérer le nom du délégué
        $delegue = User::find($delegueId);
        if ($delegue) {
            $this->delegueName = $delegue->firstname.' '.$delegue->lastname;
        }
    }

    public function activeDelegue()
    {
        try {
            $delegue = User::find($this->delegueId);

            if (!$delegue) {
                $this->alert('error', 'Délégué non trouvé.', [
                    'position' => 'top-end',
                    'timer' => 3000,
                    'toast' => true,
                ]);
                return;
            }

            if ($this->status == 1) {
                // Vérifier si le solde est égal à 0 avant de désactiver
                $solde = 0;
                $soldeResponse = $delegue->getSoldeByUser();

                if ($soldeResponse && isset($soldeResponse->object) && is_array($soldeResponse->object)) {
                    foreach ($soldeResponse->object as $account) {
                        if (isset($account->username) && $account->username === $delegue->username_panelys) {
                            $solde = $account->balance ?? 0;
                            break;
                        }
                    }
                }

                if ($solde > 0) {
                    $this->alert('error', 'Action impossible : le solde du compte doit être égal à 0 F pour désactiver ce délégué. Retirez les fonds du délégué, puis réessayez.', [
                        'position' => 'top-end',
                        'timer' => 10000,
                        'toast' => true,
                    ]);
                    return;
                }

                // Désactiver le délégué
                $delegue->disable();
                $message = 'Délégué désactivé avec succès.';
            } else {
                // Activer le délégué
                $delegue->enable();
                $message = 'Délégué activé avec succès.';
            }

            $this->alert('success', $message, [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
            ]);

            $this->emit('delegueStatusChanged', $this->delegueId, !$this->status);
            $this->emit('refreshList'); // Émettre un événement pour rafraîchir le tableau
            $this->closeModal();
        } catch (\Exception $e) {
            $this->alert('error', 'Une erreur est survenue lors de la mise à jour du statut du délégué.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
            ]);
        }
    }

    public function render()
    {
        return view('livewire.delegue.status-delegue');
    }
}
