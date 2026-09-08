<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Purchase;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  FENÊTRE « ÉTAT DU PAIEMENT » D'UN ACHAT
 * ============================================================================
 *
 * Ouverte depuis le détail d'une transaction, sous le bouton « Réclamation ».
 * Elle répond à une seule question, celle que pose le support : le producteur
 * a-t-il reçu son argent ?
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE N'EST PLUS UNE COLONNE DE LA LISTE
 * ----------------------------------------------------------------------------
 *
 * L'état vivait dans une colonne de l'historique des achats. La liste devait
 * alors rapprocher l'opération Panelys de chaque ligne, ce qui imposait une
 * sous-requête corrélée sur toute la page — Purchase::farmerPayout() refait une
 * requête à chaque appel et son commentaire en interdit l'usage en liste.
 *
 * Ici, il n'y a qu'UN achat. La relation redevient l'outil prévu pour ce cas,
 * la sous-requête a pu disparaître du service de liste, et l'écran des achats
 * s'allège d'autant.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA RÈGLE N'EST PAS ICI
 * ----------------------------------------------------------------------------
 *
 * Tout le raisonnement — dépôt-vente, canal, état du versement — vit dans
 * Purchase::etatVersement(), qui est testé. Ce composant ne fait que charger
 * l'achat et remettre le verdict à sa vue. Une règle métier recopiée dans un
 * composant Livewire n'est plus testable sans monter Livewire, et finit par
 * diverger de l'originale.
 */
class EtatVersementModal extends ModalComponent
{
    /** Remis par l'appelant : Livewire.emit('openModal', ..., { purchaseId: '…' }). */
    public $purchaseId;

    /** @var Purchase|null */
    public $purchase;

    /** @var array{libelle:string, ton:string, detail:string}|null */
    public $etat;

    public function mount()
    {
        $this->purchase = Purchase::find($this->purchaseId);

        // Un achat introuvable ne doit pas casser la fenêtre : la vue affiche
        // alors un message, plutôt qu'une erreur 500 sur un clic.
        $this->etat = $this->purchase ? $this->purchase->etatVersement() : null;
    }

    public static function modalMaxWidth(): string
    {
        return 'lg';
    }

    public function render()
    {
        return view('livewire.purchase.etat-versement-modal');
    }
}
