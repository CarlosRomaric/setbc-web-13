<?php

namespace App\Http\Livewire\Purchase;

use App\Jobs\PurchaseExportDataJob;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Support\Facades\Validator;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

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

        // Les espaces d'un copier-coller sont retirés : c'est l'adresse NETTOYÉE
        // qui partira dans le job.
        $this->email = trim((string) $this->email);

        /**
         * ⚠️ LE FORMAT DE L'ADRESSE EST VÉRIFIÉ ICI, AVANT LA MISE EN FILE.
         *
         * Incident PROD du 28/10/2026 : « banysalimata1@gmail.;com » est passée,
         * car seul le champ vide était refusé. Le job a écrit son classeur, puis
         * Swiftmailer a rejeté l'adresse à l'envoi — et le mail d'échec de
         * failed(), adressé au même endroit, a échoué lui aussi. L'utilisatrice
         * n'a jamais rien reçu.
         *
         * Le « type="email" » du champ ne protège pas : le navigateur ne le
         * contrôle qu'à la soumission d'un <form>, et ce bouton passe par
         * « wire:click ».
         *
         * ⚠️ POURQUOI « email:rfc,filter » — LES DEUX CONTRÔLES ENSEMBLE
         *
         * - « rfc » est EXACTEMENT le contrôle que Swiftmailer applique à l'envoi
         *   (Egulias RFCValidation, dans Swift_Mime_Headers_MailboxHeader). Une
         *   adresse acceptée ici ne peut donc plus être refusée par le mail :
         *   c'est garanti par construction, pas seulement constaté sur des
         *   exemples. Il suffit à lui seul à rejeter l'adresse de l'incident.
         * - « filter » (FILTER_VALIDATE_EMAIL de PHP) ajoute un refus des
         *   adresses atypiques que la norme tolère mais qu'aucun utilisateur ne
         *   saisit volontairement : « user@gmail » sans extension, caractères
         *   accentués, commentaires entre parenthèses.
         */
        if (Validator::make(['email' => $this->email], ['email' => 'required|email:rfc,filter'])->fails()) {
            $this->emailError = 'Veuillez renseigner une adresse email valide';
            $this->alert('error', $this->emailError);

            return;
        }

        if (empty($this->startDate) || empty($this->endDate)) {
            $this->dateError = 'Veuillez sélectionner une période complète (date de début et date de fin)';
            $this->alert('error', 'Veuillez sélectionner une période complète');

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
