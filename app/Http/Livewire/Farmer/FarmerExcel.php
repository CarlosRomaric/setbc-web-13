<?php

namespace App\Http\Livewire\Farmer;

use App\Jobs\ExportFarmerDataJob;
use App\Support\CampagnePeriode;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  LA FENÊTRE D'EXTRACTION DES PRODUCTEURS
 * ============================================================================
 *
 * Elle ne fait que deux choses : demander une adresse, et remettre au job LE
 * CONTEXTE DE L'ÉCRAN — la campagne, la période, les critères de recherche.
 *
 * ⚠️ **CE CONTEXTE NE PEUT ÊTRE LU QU'ICI.** Le job s'exécute plus tard, dans un
 * autre processus, sans session ni utilisateur connecté.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA LIMITATION À UNE SEMAINE A ÉTÉ RETIRÉE
 * ----------------------------------------------------------------------------
 *
 * La version précédente imposait deux dates, et poussait automatiquement la date
 * de fin à « début + 7 jours ». C'était un contournement d'un problème de
 * mémoire : l'export accumulait toutes les lignes avant de fabriquer le
 * classeur, et mourait sur les gros volumes.
 *
 * Ce problème n'existe plus — le classeur s'écrit ligne par ligne sur le disque
 * (voir FarmerExportService). La contrainte n'a donc plus d'objet, et le Conseil
 * peut extraire une campagne entière.
 *
 * 🐞 Elle ne servait d'ailleurs à rien : les deux dates étaient bien envoyées au
 * job, mais celui-ci attendait d'autres paramètres à ces positions et les
 * ignorait. **Le fichier contenait tous les producteurs du périmètre**, semaine
 * ou pas. Voir ExportFarmerDataJob.
 *
 * ----------------------------------------------------------------------------
 *  LA PÉRIODE VIENT DE L'ÉCRAN, PAS DE CETTE FENÊTRE
 * ----------------------------------------------------------------------------
 *
 * ⚠️ C'est le changement de principe. L'extraction doit correspondre EXACTEMENT
 * aux filtres appliqués à l'écran : la laisser saisir ses propres dates, comme
 * avant, garantissait au contraire l'écart entre les deux. La fenêtre AFFICHE
 * donc le périmètre retenu, et ne le laisse pas modifier.
 */
class FarmerExcel extends ModalComponent
{
    use LivewireAlert;

    public $email;

    public $userId;

    /**
     * Le contexte de l'écran, déposé par FarmerTable::exportSelected().
     * Clés : « year_id », « start_date », « end_date », « search », « advanced ».
     */
    public array $contexte = [];

    public $emailError = '';

    public function mount($userId = null, array $contexte = [])
    {
        $this->userId = $userId;
        $this->contexte = $contexte;
    }

    /**
     * Le périmètre, en une phrase lisible — pour que l'utilisateur sache ce
     * qu'il va recevoir AVANT de lancer une extraction qui arrive par courriel.
     */
    public function getPerimetreProperty(): string
    {
        $campagneId = $this->contexte['year_id'] ?? null;

        $debut = $this->contexte['start_date'] ?? null;
        $fin = $this->contexte['end_date'] ?? null;

        if (! $campagneId) {
            // ⚠️ Annoncer « Toutes les campagnes » tout court alors que deux
            // dates bornent l'export ferait croire à un fichier complet.
            return ($debut || $fin)
                ? 'Toutes les campagnes — du ' . ($debut ?: '…') . ' au ' . ($fin ?: '…')
                : 'Toutes les campagnes';
        }

        $periode = CampagnePeriode::pour(
            $campagneId,
            $this->contexte['start_date'] ?? null,
            $this->contexte['end_date'] ?? null
        );

        $campagne = $periode->campagne();
        $libelle = $campagne ? $campagne->name : 'Campagne sélectionnée';

        if (! $periode->estRestreinte()) {
            return $libelle . ' — campagne entière';
        }

        return $libelle . ' — du ' . ($periode->debut() ?: '…') . ' au ' . ($periode->fin() ?: '…');
    }

    public function exportSelected()
    {
        $this->emailError = '';

        if (empty($this->email) || ! filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            // ⚠️ L'adresse est validée ICI, et pas seulement dans le navigateur :
            // c'est elle qui décide où part un fichier contenant des données
            // nominatives de producteurs.
            $this->emailError = "Veuillez renseigner une adresse email valide";
            $this->alert('error', $this->emailError);

            return;
        }

        ExportFarmerDataJob::dispatch(
            $this->userId,
            $this->email,
            $this->nomDuFichier(),
            $this->contexte
        );

        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt.');
    }

    /**
     * Le nom du fichier porte le périmètre : un utilisateur qui lance plusieurs
     * extractions dans la journée doit pouvoir les distinguer dans sa boîte.
     *
     * ⚠️ Il finit dans un chemin de fichier : on n'y laisse que des caractères
     * sûrs. Sans cela, un nom de campagne contenant « / » écrirait ailleurs que
     * dans le dossier prévu.
     */
    private function nomDuFichier(): string
    {
        $morceaux = ['document-liste-des-producteurs'];

        if (! empty($this->contexte['start_date'])) {
            $morceaux[] = 'du-' . $this->contexte['start_date'];
        }

        if (! empty($this->contexte['end_date'])) {
            $morceaux[] = 'au-' . $this->contexte['end_date'];
        }

        if (count($morceaux) === 1) {
            $morceaux[] = date('Y-m-d');
        }

        return preg_replace('/[^A-Za-z0-9_-]/', '-', implode('-', $morceaux));
    }

    public function render()
    {
        return view('livewire.farmer.farmer-excel');
    }
}
