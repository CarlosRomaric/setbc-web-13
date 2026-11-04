<?php

namespace App\Http\Livewire\Agribusiness;

use App\Jobs\ExportAgribusinessDataJob;
use App\Services\Agribusiness\AgribusinessListService;
use App\Support\CampagnePeriode;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

/**
 * ============================================================================
 *  LA FENÊTRE D'EXTRACTION DES COOPÉRATIVES
 * ============================================================================
 *
 * Elle ne fait que deux choses : demander une adresse, et remettre au job LE
 * CONTEXTE DE L'ÉCRAN.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA PÉRIODE VIENT DE L'ÉCRAN, PAS DE CETTE FENÊTRE
 * ----------------------------------------------------------------------------
 *
 * C'est le changement de principe. L'extraction doit correspondre EXACTEMENT
 * aux filtres appliqués à l'écran — campagne, période, statut d'activité,
 * agrément, délégation régionale.
 *
 * Or cette fenêtre EXIGEAIT deux dates à elle, qui portaient de surcroît sur la
 * date de CRÉATION des coopératives quand l'écran filtre sur leur ACTIVITÉ.
 * L'utilisateur pouvait donc recevoir un fichier sans aucun rapport avec ce
 * qu'il regardait, sans que rien ne le signale — deux dates saisies au hasard
 * suffisaient. La fenêtre AFFICHE désormais le périmètre retenu, et ne le laisse
 * pas modifier.
 */
class AgribusinessExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;

    public $email;

    /** Le contexte déposé par AgribusinessTable::exportSelected(). */
    public $queryAgribusiness = [];

    public $emailError = '';

    public function rules()
    {
        return [
            'email' => 'required|email',
        ];
    }

    /**
     * Le périmètre, en une phrase lisible — pour que l'utilisateur sache ce
     * qu'il va recevoir AVANT de lancer une extraction qui arrive par courriel.
     */
    public function getPerimetreProperty(): string
    {
        $campagneId = $this->queryAgribusiness['campagne_activite'] ?? null;

        if (! $campagneId) {
            return 'Toutes les coopératives du périmètre';
        }

        $periode = CampagnePeriode::pour(
            $campagneId,
            $this->queryAgribusiness['debut_activite'] ?? null,
            $this->queryAgribusiness['fin_activite'] ?? null
        );

        $campagne = $periode->campagne();
        $morceaux = [$campagne ? $campagne->name : 'Campagne sélectionnée'];

        $morceaux[] = $periode->estRestreinte()
            ? 'du ' . ($periode->debut() ?: '…') . ' au ' . ($periode->fin() ?: '…')
            : 'campagne entière';

        $criteres = (array) ($this->queryAgribusiness['criteres'] ?? []);

        $statuts = [
            AgribusinessListService::ACTIVE => 'actives seulement',
            AgribusinessListService::INACTIVE => 'inactives seulement',
            AgribusinessListService::AGREEE => 'agréées seulement',
            AgribusinessListService::NON_AGREEE => 'non agréées seulement',
        ];

        foreach (['activity_status', 'agrement_status'] as $cle) {
            $valeur = $criteres[$cle] ?? null;

            if (isset($statuts[$valeur])) {
                $morceaux[] = $statuts[$valeur];
            }
        }

        if (! empty($criteres['delegation_filter'])) {
            $morceaux[] = 'une seule délégation régionale';
        }

        return implode(' — ', $morceaux);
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

        ExportAgribusinessDataJob::dispatch(
            $this->queryAgribusiness,
            $this->email,
            'document-liste-des-cooperatives-' . date('d-m-Y-H-i')
        );

        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function render()
    {
        return view('livewire.agribusiness.agribusiness-excel');
    }
}
