<?php

namespace App\Http\Livewire\ChargementItem;

use Livewire\Component;
use App\Models\ChargementItem;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportChargementItemDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;

/**
 * ============================================================================
 *  EXPORTER LES ÉLÉMENTS D'UN CHARGEMENT — LA PÉRIODE EST FACULTATIVE
 * ============================================================================
 *
 * Cette fenêtre demande une adresse e-mail, éventuellement une période, puis
 * confie le travail à ExportChargementItemDataJob : le fichier est préparé en
 * tâche de fond et envoyé par mail.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI A CHANGÉ, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 * Avant, on ne pouvait PAS exporter un chargement en entier. Trois verrous s'y
 * opposaient, et il fallait lever les trois :
 *
 *   1. les deux dates étaient obligatoires ;
 *   2. la date de fin était calculée automatiquement à « début + 7 jours » ;
 *   3. le champ « date de fin » était en lecture seule à l'écran.
 *
 * Autrement dit, l'utilisateur ne choisissait pas une période : il choisissait
 * un point de départ, et recevait une semaine. Un chargement étalé sur trois
 * semaines demandait donc trois extractions, à recoller à la main.
 *
 * Désormais : les deux dates sont facultatives, et les laisser vides signifie
 * « tout le chargement ». Une période reste possible pour qui veut restreindre.
 *
 * ⚠️ POURQUOI CE N'EST PAS QU'UNE SUPPRESSION DE CONTRÔLE. Les dates bornaient
 * aussi, par effet de bord, la quantité de lignes extraites. En les rendant
 * facultatives on retire ce garde-fou accidentel : c'est le filtre sur le
 * chargement qui doit tenir le périmètre, et il est désormais exigé côté job
 * (voir ExportChargementItemDataJob).
 */
class ChargementItemExcel extends ModalComponent
{
    use LivewireAlert;
    public $email, $queryChargementItem;
    public $referenceChargement;
    public $startDate = null;
    public $endDate = null;
    public $emailError;
    public $dateError;

    public function rules()
    {
       $rules = [
            'email' => 'required|email',
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date',
        ];

        return $rules;
    }

    public function exportSelected()
    {
        // Réinitialiser les erreurs
        $this->emailError = '';
        $this->dateError = '';

        // Validation de l'email : c'est la seule donnée réellement obligatoire,
        // puisque c'est par là que le fichier arrive.
        if (empty($this->email)) {
            $this->emailError = 'Veuillez renseigner l\'email';
            $this->alert('error', 'Veuillez renseigner l\'email');
            return;
        }

        // La période est facultative. Deux dates vides = tout le chargement.
        //
        // En revanche, une SEULE date remplie serait ambiguë : « à partir du 3 »
        // ou « jusqu'au 3 » ? Le job, lui, saurait quoi en faire (il applique
        // chaque borne indépendamment), mais l'utilisateur qui n'a rempli qu'un
        // champ a presque toujours oublié l'autre. On le lui dit plutôt que de
        // lui envoyer un fichier qui ne correspond pas à ce qu'il croyait.
        $debutSeul = !empty($this->startDate) && empty($this->endDate);
        $finSeule  = empty($this->startDate) && !empty($this->endDate);

        if ($debutSeul || $finSeule) {
            $this->dateError = 'Renseignez les deux dates, ou laissez-les vides pour exporter tout le chargement';
            $this->alert('error', 'Renseignez les deux dates, ou laissez-les vides pour tout exporter');
            return;
        }

        // Validation pour s'assurer que la date de début est avant la date de fin
        if (!empty($this->startDate) && !empty($this->endDate) && $this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }

        // Mise à jour des dates dans le queryChargementItem. Des valeurs nulles
        // sont volontaires : le job ne pose alors aucune borne temporelle.
        $this->queryChargementItem['start_date'] = $this->startDate;
        $this->queryChargementItem['end_date'] = $this->endDate;

        ExportChargementItemDataJob::dispatch(
            $this->queryChargementItem,
            $this->email,
            $this->nomDuFichier(),
            $this->startDate,
            $this->endDate
        );

        $this->closeModal();
        $this->alert('success','Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    /**
     * Le nom du classeur envoyé par mail.
     *
     * Il porte la période quand il y en a une, et le dit franchement quand il
     * n'y en a pas : deux fichiers reçus le même jour doivent pouvoir être
     * distingués sans les ouvrir.
     */
    private function nomDuFichier(): string
    {
        $base = 'document-liste-des-éléments-du-chargement-' . $this->referenceChargement;

        if (empty($this->startDate) || empty($this->endDate)) {
            return $base . '-tout-le-chargement';
        }

        return $base . '-' . $this->startDate . '-au-' . $this->endDate;
    }

    public function render()
    {
        return view('livewire.chargement-item.chargement-item-excel');
    }
}
