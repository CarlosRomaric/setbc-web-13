<?php

namespace App\Http\Livewire\Farmer;

use App\Jobs\ExportFarmerDataJob;
use App\Support\CampagnePeriode;
use Illuminate\Support\Str;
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
     * ============================================================================
     *  LE NOM DU FICHIER PORTE LE PÉRIMÈTRE
     * ============================================================================
     *
     * La règle tient en une phrase : le nom annonce la CAMPAGNE, puis la
     * PÉRIODE si l'utilisateur en a choisi une. Quand rien n'est sélectionné, la
     * date d'extraction s'ajoute pour que deux fichiers ne portent pas le même
     * nom.
     *
     *   document-liste-des-producteurs-Campagne-principale-2025-2026
     *   document-liste-des-producteurs-Campagne-principale-2025-2026-du-2026-03-01-au-2026-04-30
     *   document-liste-des-producteurs-toutes-campagnes-2026-09-22
     *
     * 🐞 CE QUI MANQUAIT : le nom ne portait QUE les dates. Une extraction sur
     * une campagne entière n'en a pas — debut() et fin() valent alors null (voir
     * CampagnePeriode) — et le fichier s'appelait donc
     * « document-liste-des-producteurs-2026-09-22 », sans le moindre indice de la
     * campagne demandée. Deux extractions de deux campagnes différentes le même
     * jour arrivaient sous le MÊME nom dans la boîte mail.
     *
     * ⚠️ LA FENÊTRE ANNONÇAIT DÉJÀ CE PÉRIMÈTRE À L'ÉCRAN (voir
     * getPerimetreProperty), mais le fichier, lui, l'oubliait. C'est le fichier
     * qu'on retrouve trois semaines plus tard, pas l'écran.
     */
    private function nomDuFichier(): string
    {
        $morceaux = ['document-liste-des-producteurs', $this->libelleDuPerimetre()];

        if (! empty($this->contexte['start_date'])) {
            $morceaux[] = 'du-' . $this->contexte['start_date'];
        }

        if (! empty($this->contexte['end_date'])) {
            $morceaux[] = 'au-' . $this->contexte['end_date'];
        }

        // Ni campagne ni période : sans repère, deux extractions se ressemblent.
        if (count($morceaux) === 2 && empty($this->contexte['year_id'])) {
            $morceaux[] = date('Y-m-d');
        }

        return $this->assainir(implode('-', $morceaux));
    }

    /**
     * Le nom de la campagne retenue, ou « toutes-campagnes ».
     *
     * ⚠️ « Campagne sélectionnée » EST UN REPLI, PAS UN LIBELLÉ NORMAL : il ne
     * sort que si l'identifiant de campagne ne correspond à aucune ligne — une
     * campagne supprimée entre l'affichage et l'envoi, par exemple. Mieux vaut
     * un nom vague qu'un « null » au milieu du fichier.
     */
    private function libelleDuPerimetre(): string
    {
        $campagneId = $this->contexte['year_id'] ?? null;

        if (! $campagneId) {
            return 'toutes-campagnes';
        }

        $campagne = CampagnePeriode::pour($campagneId)->campagne();

        return $campagne ? $campagne->name : 'campagne-selectionnee';
    }

    /**
     * Rend une chaîne utilisable comme nom de fichier.
     *
     * ⚠️ Str::ascii() D'ABORD, ET CE N'EST PAS COSMETIQUE. Le nettoyage qui suit
     * travaille OCTET PAR OCTET : en UTF-8, un « é » en occupe deux, et devenait
     * donc DEUX tirets — « intermédiaire » s'écrivait « interm--diaire ». La
     * translitération règle le cas à la source.
     *
     * ⚠️ Le nom finit dans un chemin de fichier ET dans un en-tête de courriel :
     * on n'y laisse que des caractères sûrs. Sans cela, un nom de campagne
     * contenant « / » écrirait ailleurs que dans le dossier prévu.
     */
    private function assainir(string $valeur): string
    {
        $valeur = preg_replace('/[^A-Za-z0-9_-]/', '-', Str::ascii($valeur));

        // « 2025 - 2026 » produit trois tirets d'affilée : on les replie.
        return trim(preg_replace('/-+/', '-', $valeur), '-');
    }

    public function render()
    {
        return view('livewire.farmer.farmer-excel');
    }
}
