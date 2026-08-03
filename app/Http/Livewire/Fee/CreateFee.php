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
 * Deux montants seulement, et le total mixte affiché en direct — le producteur
 * qui règle une partie sur sa carte et une partie sur son compte Mobile Money
 * supporte les deux frais, et c'est ce total-là qui lui sera montré.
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
            // integer|min:0 — les frais sont des entiers de francs (le franc CFA
            // n'a pas de centimes) et ne peuvent pas être négatifs.
            'feesMobileMoney' => 'required|integer|min:0',
            'feesPush' => 'required|integer|min:0',
        ];
    }

    protected function messages(): array
    {
        return [
            'feesMobileMoney.required' => 'Indiquez les frais Mobile Money (0 s\'il n\'y en a pas).',
            'feesMobileMoney.integer' => 'Les frais doivent être un nombre entier de francs.',
            'feesMobileMoney.min' => 'Les frais ne peuvent pas être négatifs.',
            'feesPush.required' => 'Indiquez les frais de la carte push (0 s\'il n\'y en a pas).',
            'feesPush.integer' => 'Les frais doivent être un nombre entier de francs.',
            'feesPush.min' => 'Les frais ne peuvent pas être négatifs.',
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

    /**
     * Le total d'un règlement mixte, mis à jour pendant la saisie.
     *
     * C'est le montant que verra un producteur réglé en partie sur sa carte et en
     * partie sur son compte Mobile Money. L'afficher ici évite au gestionnaire de
     * découvrir le total sur le terrain.
     */
    public function getFeesMixteProperty(): int
    {
        return (int) $this->feesMobileMoney + (int) $this->feesPush;
    }

    public function render()
    {
        return view('livewire.fee.create-fee', [
            'currency' => config('fees.currency', 'XOF'),
        ]);
    }
}
