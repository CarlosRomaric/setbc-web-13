<?php

namespace App\Http\Livewire\Fee;

use App\Models\Fee;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  LE FORMULAIRE D'UN BARÈME DE FRAIS — DANS UN POPUP
 * ============================================================================
 *
 * Ce composant est une FENÊTRE MODALE (il étend ModalComponent). Il s'ouvre
 * par-dessus la liste quand on clique sur « Nouveau barème », ou sur « Éditer »
 * d'une ligne. Le même popup sert donc à CRÉER et à MODIFIER : c'est la présence
 * d'un id au montage qui fait la différence.
 *
 * Deux taux seulement, en pourcentage : celui d'un règlement Mobile Money et
 * celui d'un règlement sur la carte push.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. On reprotège l'ouverture du popup ET
 * l'enregistrement avec la même permission.
 */
class CreateFee extends ModalComponent
{
    use LivewireAlert;
    use AuthorizesFeeManagement;

    /** null = on crée ; sinon = l'UUID du barème en cours d'édition. */
    public ?string $editingId = null;

    // Champs du formulaire.
    public $feesMobileMoney = 0;
    public $feesPush = 0;

    /**
     * Mettre ce barème en vigueur en l'enregistrant.
     *
     * Coché par défaut à la création : saisir un barème sans l'appliquer est
     * l'exception, pas la règle. À l'édition, la case reflète l'état réel.
     */
    public bool $isActive = true;

    protected function rules(): array
    {
        return [
            /**
             * Des TAUX en pourcentage : on saisit 1 pour 1 %, 20 pour 20 %.
             *
             * - integer : la colonne en base est entière. Tant qu'elle l'est, un
             *   « 1,5 » saisi serait tronqué à 1 en silence — mieux vaut le refuser
             *   franchement. Le jour où un taux à virgule sera nécessaire, il
             *   faudra d'abord passer la colonne en decimal.
             * - max:100 : au-delà de 100 %, les frais dépasseraient le montant même
             *   de l'achat. C'est toujours une erreur de saisie.
             */
            'feesMobileMoney' => 'required|integer|min:0|max:100',
            'feesPush' => 'required|integer|min:0|max:100',
        ];
    }

    protected function messages(): array
    {
        return [
            'feesMobileMoney.required' => 'Indiquez le taux Mobile Money (0 s\'il n\'y a pas de frais).',
            'feesMobileMoney.integer' => 'Le taux doit être un nombre entier de pourcent (1 pour 1 %).',
            'feesMobileMoney.min' => 'Le taux ne peut pas être négatif.',
            'feesMobileMoney.max' => 'Le taux ne peut pas dépasser 100 %.',
            'feesPush.required' => 'Indiquez le taux de la carte push (0 s\'il n\'y a pas de frais).',
            'feesPush.integer' => 'Le taux doit être un nombre entier de pourcent (1 pour 1 %).',
            'feesPush.min' => 'Le taux ne peut pas être négatif.',
            'feesPush.max' => 'Le taux ne peut pas dépasser 100 %.',
        ];
    }

    public function mount(?string $feeId = null): void
    {
        $this->authorizeManager();

        if ($feeId !== null) {
            $fee = Fee::findOrFail($feeId);

            $this->editingId = $fee->id;
            $this->feesMobileMoney = (int) $fee->fees_mobile_money;
            $this->feesPush = (int) $fee->fees_push;
            $this->isActive = (bool) $fee->is_active;
        }
    }

    public function save(): void
    {
        $this->authorizeManager();

        $this->validate();

        $payload = [
            'fees_mobile_money' => (int) $this->feesMobileMoney,
            'fees_push' => (int) $this->feesPush,
        ];

        if ($this->editingId !== null) {
            $fee = Fee::findOrFail($this->editingId);
            $fee->update($payload);
        } else {
            // is_active est posé ci-dessous, jamais ici : passer par activate()
            // est ce qui garantit qu'un seul barème reste en vigueur.
            $fee = Fee::create($payload + ['is_active' => false, 'created_by' => auth()->id()]);
        }

        // ⚠️ ON PASSE TOUJOURS PAR activate() / deactivate(), JAMAIS PAR UN UPDATE
        // DIRECT DE is_active.
        //
        // activate() bascule d'abord l'ancien barème actif, dans une transaction.
        // Un « update(['is_active' => true]) » écrit ici laisserait DEUX barèmes en
        // vigueur, et c'est alors l'ordre de tri qui déciderait lequel s'applique —
        // sans que rien ne signale l'anomalie.
        if ($this->isActive) {
            $fee->activate();
        } else {
            $fee->deactivate();
        }

        $wasEditing = $this->editingId !== null;

        $this->closeModal();
        $this->emit('refreshList');

        $this->alert('success', $wasEditing ? 'Barème mis à jour.' : 'Barème enregistré.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }

    public function render()
    {
        return view('livewire.fee.create-fee');
    }
}
