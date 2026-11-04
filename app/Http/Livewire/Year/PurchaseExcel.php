<?php

namespace App\Http\Livewire\Year;

use App\Jobs\PurchaseExportDataJob;
use App\Services\Purchase\PurchaseExportService;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use App\Http\Livewire\Concerns\ValidatesExportEmail;
use App\Http\Livewire\Concerns\ValidatesExportPeriod;

/**
 * ============================================================================
 *  LA FENÊTRE D'EXTRACTION DES ACHATS D'UNE CAMPAGNE
 * ============================================================================
 *
 * Jumelle de Purchase\PurchaseExcel, à une clé près : « year_id », la campagne
 * consultée, transmise par l'écran.
 *
 * ⚠️⚠️ CETTE CLÉ EST TOUT L'ENJEU DE CET ÉCRAN. Elle borne le fichier à la
 * campagne demandée — en pratique une campagne PASSÉE. Se tromper ne produit
 * aucune erreur : le fichier part, il est bien formé, ses totaux s'additionnent,
 * ils décrivent simplement une autre année. Et un fichier envoyé par mail ne se
 * rattrape pas.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI A CHANGÉ
 * ----------------------------------------------------------------------------
 *
 *  1. **La période n'est plus figée à sept jours.** Le champ de fin était en
 *     lecture seule et recalculé à chaque changement de début : extraire une
 *     campagne entière demandait une cinquantaine d'allers-retours — sur un écran
 *     dont c'est précisément l'usage, puisqu'on y consulte une campagne révolue.
 *     La protection porte désormais sur le NOMBRE DE LIGNES.
 *
 *  2. **Le service d'extraction dédié a disparu.** YearPurchaseExportService
 *     dupliquait celui des achats — mêmes seize colonnes, mêmes valeurs, et les
 *     mêmes défauts : périmètre lu dans une session absente en worker, classeur
 *     monté en mémoire, filtre abandonné sur liste vide. La campagne n'étant
 *     qu'un critère, les deux extractions passent maintenant par le même service.
 */
class PurchaseExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;
    use ValidatesExportPeriod;

    public $selectedStatus;
    public $email, $queryPurchase;
    public $startDate = null;
    public $endDate = null;
    public $emailError = '';
    public $dateError = '';

    /** Le nombre d'achats de la sélection, une fois les deux dates saisies. */
    public $lignesEstimees = null;

    public function updatedStartDate()
    {
        $this->estimer();
    }

    public function updatedEndDate()
    {
        $this->estimer();
    }

    /** Compte les achats de la période choisie, dans la campagne consultée. */
    private function estimer(): void
    {
        $this->dateError = '';
        $this->lignesEstimees = null;

        // ⚠️ Pas de comptage sur une date en cours de saisie : pendant qu'on
        // tape « 2025 », le champ envoie « 0002-09-01 », que SQL Server refuse
        // (SQLSTATE[22007]). Voir Concerns\ValidatesExportPeriod.
        if (! $this->dateDePeriodeValide($this->startDate) || ! $this->dateDePeriodeValide($this->endDate)) {
            return;
        }

        if (empty($this->startDate) || empty($this->endDate) || $this->startDate > $this->endDate) {
            return;
        }

        $this->lignesEstimees = $this->service()->nombreDeLignes();
    }

    /**
     * Le service, construit avec exactement les critères de l'écran.
     *
     * ⚠️ « queryPurchase » porte « year_id ». Ne pas le filtrer ni le reconstruire
     * ici : c'est lui qui garantit que le fichier décrit la bonne année.
     */
    private function service(): PurchaseExportService
    {
        return new PurchaseExportService(array_merge(
            is_array($this->queryPurchase) ? $this->queryPurchase : [],
            [
                'start_date' => $this->startDate,
                'end_date' => $this->endDate,
            ]
        ));
    }

    /** Le plafond au-delà duquel on refuse d'extraire. Voir config/setbc.php. */
    public function getPlafondProperty(): int
    {
        return (int) config('setbc.exports.purchase_max_rows');
    }

    public function exportSelected()
    {
        $this->emailError = '';
        $this->dateError = '';

        // ⚠️ Adresse nettoyée puis vérifiée AVANT la mise en file : une adresse
        // mal formée ne se révélait qu'à l'envoi du mail, et l'utilisateur ne
        // recevait rien. Explication complète dans Concerns\ValidatesExportEmail.
        if (! $this->emailExportValide()) {
            return;
        }

        if (empty($this->startDate) || empty($this->endDate)) {
            $this->dateError = 'Veuillez sélectionner une période complète (date de début et date de fin)';
            $this->alert('error', 'Veuillez sélectionner une période complète');

            return;
        }

        // ⚠️ Une date impossible (« 0002-09-01 », « 20255-09-01 ») est refusée
        // ICI, avant le comptage qui la ferait rejeter par SQL Server.
        if (! $this->dateDePeriodeValide($this->startDate) || ! $this->dateDePeriodeValide($this->endDate)) {
            $this->dateError = $this->messageDateInvalide();
            $this->alert('error', $this->dateError);

            return;
        }

        if ($this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');

            return;
        }

        $lignes = $this->service()->nombreDeLignes();
        $this->lignesEstimees = $lignes;

        if ($lignes === 0) {
            $this->dateError = 'Aucun achat sur cette période.';
            $this->alert('warning', 'Aucun achat ne correspond à cette période.');

            return;
        }

        if ($lignes > $this->plafond) {
            $this->dateError = sprintf(
                'Cette période représente %s achats, au-delà du maximum de %s. '
                    . 'Réduisez la période, ou choisissez une coopérative.',
                number_format($lignes, 0, ',', ' '),
                number_format($this->plafond, 0, ',', ' ')
            );
            $this->alert('error', 'Sélection trop volumineuse');

            return;
        }

        PurchaseExportDataJob::dispatch(
            $this->queryPurchase,
            $this->email,
            'document-historique-des-achats-' . $this->startDate . '-au-' . $this->endDate,
            $this->startDate,
            $this->endDate
        );

        $this->closeModal();
        $this->alert(
            'success',
            'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt'
        );
    }

    public function render()
    {
        return view('livewire.year.purchase-excel');
    }
}
