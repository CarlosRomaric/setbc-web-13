<?php

namespace App\Http\Livewire\Delegation;

use App\Jobs\ExportDelegationDataJob;
use App\Support\CampagnePeriode;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

/**
 * ============================================================================
 *  LA FENÊTRE D'EXTRACTION DES DÉLÉGATIONS RÉGIONALES
 * ============================================================================
 *
 * ⚠️ **LA PÉRIODE VIENT DE L'ÉCRAN, PAS DE CETTE FENÊTRE.** Elle y était saisie
 * à part, et portait sur la date de CRÉATION de la délégation — une information
 * sans rapport avec l'activité que le fichier est censé restituer. L'utilisateur
 * pouvait donc recevoir un fichier sans aucun rapport avec ce qu'il regardait,
 * sans que rien ne le signale.
 *
 * La fenêtre AFFICHE désormais le périmètre retenu, et ne le laisse pas modifier.
 */
class DelegationExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;

    /** Le contexte déposé par DelegationTable::exportSelected(). */
    public $queryDelegation = [];

    public $email;

    public $emailError = '';

    public function rules()
    {
        return ['email' => 'required|email'];
    }

    /**
     * Le périmètre, en une phrase lisible — pour que l'utilisateur sache ce
     * qu'il va recevoir AVANT de lancer une extraction qui arrive par courriel.
     */
    public function getPerimetreProperty(): string
    {
        $campagneId = $this->queryDelegation['campagne_activite'] ?? null;

        if (! $campagneId) {
            return 'Toutes les délégations régionales';
        }

        $periode = CampagnePeriode::pour(
            $campagneId,
            $this->queryDelegation['debut_activite'] ?? null,
            $this->queryDelegation['fin_activite'] ?? null
        );

        $campagne = $periode->campagne();
        $libelle = $campagne ? $campagne->name : 'Campagne sélectionnée';

        return $periode->estRestreinte()
            ? $libelle . ' — du ' . ($periode->debut() ?: '…') . ' au ' . ($periode->fin() ?: '…')
            : $libelle . ' — campagne entière';
    }

    public function exportSelected()
    {
        $this->emailError = '';

        // ⚠️ Adresse nettoyée puis vérifiée AVANT la mise en file : une adresse
        // mal formée ne se révélait qu'à l'envoi du mail, et l'utilisateur ne
        // recevait rien. Explication complète dans Concerns\ValidatesExportEmail.
        if (! $this->emailExportValide()) {
            return;
        }

        ExportDelegationDataJob::dispatch(
            $this->queryDelegation,
            $this->email,
            'document-liste-des-delegations-' . date('d-m-Y-H-i')
        );

        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.delegation.delegation-excel');
    }
}
