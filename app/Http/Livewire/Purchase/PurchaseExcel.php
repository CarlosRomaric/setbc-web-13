<?php

namespace App\Http\Livewire\Purchase;

use App\Jobs\PurchaseExportDataJob;
use App\Services\Purchase\PurchaseExportService;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use App\Http\Livewire\Concerns\ValidatesExportEmail;
use App\Http\Livewire\Concerns\ValidatesExportPeriod;

/**
 * ============================================================================
 *  LA FENÊTRE D'EXTRACTION DE L'HISTORIQUE DES ACHATS
 * ============================================================================
 *
 * ⚠️ CE QUI A CHANGÉ, ET POURQUOI
 *
 * La période était FIGÉE À SEPT JOURS : choisir une date de début calculait
 * automatiquement la date de fin, et le champ correspondant était en lecture
 * seule. Extraire une campagne demandait donc une cinquantaine d'allers-retours,
 * et autant de fichiers à recoller à la main.
 *
 * Ce n'était même pas un bon garde-fou. Borner en JOURS ne dit rien du VOLUME
 * réellement demandé : une délégation de trois coopératives sur six mois pèse
 * quelques centaines de lignes, là où le Conseil sur trois mois à l'échelle
 * nationale en pèse des dizaines de milliers. La même limite brimait les uns et
 * protégeait mal les autres.
 *
 * On compte donc les lignes AVANT de lancer quoi que ce soit. C'est une requête
 * indexée, immédiate, et elle permet de répondre tout de suite — au lieu de
 * laisser l'utilisateur attendre un mail qui n'arriverait jamais.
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

    /**
     * Le nombre d'achats de la sélection, une fois les deux dates saisies.
     *
     * Affiché dans la fenêtre pour que l'utilisateur sache ce qu'il demande AVANT
     * de valider. Vaut null tant que la période n'est pas complète.
     */
    public $lignesEstimees = null;

    public function updatedStartDate()
    {
        $this->estimer();
    }

    public function updatedEndDate()
    {
        $this->estimer();
    }

    /**
     * Compte les achats de la période choisie.
     *
     * ⚠️ ON NE COMPTE PAS À CHAQUE FRAPPE : les deux champs sont en « lazy », donc
     * cette méthode ne se déclenche qu'à la sortie d'un champ. Sur une table de
     * plus de 54 000 achats, un comptage à chaque caractère saisi serait une
     * mauvaise idée.
     */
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

    /** Le service, construit avec exactement les critères de l'écran. */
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

        /**
         * ⚠️ RIEN À EXTRAIRE : ON LE DIT, ON N'ENVOIE PAS UN FICHIER VIDE.
         *
         * Recevoir par mail un classeur ne contenant que sa ligne d'en-têtes est
         * déroutant : l'utilisateur croit à une panne et recommence.
         */
        if ($lignes === 0) {
            $this->dateError = 'Aucun achat sur cette période.';
            $this->alert('warning', 'Aucun achat ne correspond à cette période.');

            return;
        }

        /**
         * ⚠️ LE GARDE-FOU, ET SON MESSAGE.
         *
         * On donne le CHIFFRE. « Réduisez la période » sans rien d'autre laisse
         * l'utilisateur deviner de combien ; savoir qu'il en demande 180 000 pour
         * un plafond de 100 000 lui dit quoi faire.
         */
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
        return view('livewire.purchase.purchase-excel');
    }
}
