<?php

namespace App\Http\Livewire\Farmer;

use Livewire\Component;

/**
 * ============================================================================
 *  LA RECHERCHE MULTICRITÈRE DES PRODUCTEURS
 * ============================================================================
 *
 * Le pendant, pour la liste des producteurs, de ce que Purchase\AdvancedPurchaseFilter
 * fait pour les achats : on choisit jusqu'à 4 critères dans un menu, on les
 * renseigne, on valide — et la table se met à jour.
 *
 * ⚠️ **NE PAS CONFONDRE AVEC `Farmer\AdvancedPurchaseFilter`**, qui vit dans le
 * même dossier. Celui-là filtre les ACHATS d'UN producteur, sur sa fiche détail
 * (`backend/farmer/show.blade.php`). Celui-ci filtre la LISTE des producteurs.
 * Deux écrans différents, deux composants différents.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DES CRITÈRES NOMMÉS PLUTÔT QU'UNE SEULE CASE DE RECHERCHE
 * ----------------------------------------------------------------------------
 *
 * Il y a **plus d'un million de producteurs en production**. Une case unique
 * oblige la base à tenter le terme sur toutes les colonnes à la fois ; un critère
 * nommé ne vise qu'une colonne, celle que l'utilisateur avait en tête. C'est plus
 * rapide à exécuter, et surtout plus prévisible pour celui qui cherche.
 *
 * Ce composant ne filtre RIEN lui-même : il rassemble des valeurs et les émet.
 * C'est FarmerTable qui décide de ce qu'elles veulent dire — et qui, seul, sait
 * garder le cloisonnement (une coopérative ne voit que ses producteurs).
 */
class AdvancedFarmerFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
    public $showFilterMenu = false;

    /**
     * Les critères proposés. La CLÉ est ce que FarmerTable reconnaîtra ; ajouter
     * une entrée ici sans l'y traiter ne produit rien (le filtre sera ignoré, pas
     * une erreur).
     */
    public $availableFilters = [
        'matricule'   => 'Matricule',
        'nom'         => 'Nom du producteur',
        'prenom'      => 'Prénom du producteur',
        'telephone'   => 'Téléphone producteur',
        'cooperative' => 'Coopérative',
        'periode'     => 'Période (dates)',
    ];

    protected $listeners = [
        'resetAdvancedFilters' => 'resetFilters',
    ];

    /** Quatre critères au maximum : au-delà, l'écran devient illisible. */
    public function addFilter($filterKey)
    {
        if (! in_array($filterKey, $this->activeFilters) && count($this->activeFilters) < 4) {
            $this->activeFilters[] = $filterKey;
            $this->filterValues[$filterKey] = '';
            $this->showFilterMenu = false;
        }
    }

    public function removeFilter($filterKey)
    {
        $this->activeFilters = array_diff($this->activeFilters, [$filterKey]);
        unset($this->filterValues[$filterKey]);
    }

    public function applyFilters()
    {
        $cleaned = $this->filterValues;

        // Le téléphone est saisi avec des espaces, des tirets, parfois un
        // indicatif : on ne garde que les chiffres, sinon « 07 00 00 » ne
        // retrouverait jamais « 0700000001 » stocké sans séparateur.
        if (isset($cleaned['telephone'])) {
            $cleaned['telephone'] = preg_replace('/[^0-9]/', '', $cleaned['telephone']);
        }

        // Deux dates saisies à l'envers : on les remet dans l'ordre plutôt que de
        // renvoyer une liste vide que l'utilisateur ne saurait pas expliquer.
        if (isset($cleaned['periode']) && is_array($cleaned['periode'])) {
            $start = $cleaned['periode']['start'] ?? null;
            $end   = $cleaned['periode']['end'] ?? null;

            if ($start && $end && $start > $end) {
                $cleaned['periode'] = ['start' => $end, 'end' => $start];
            }
        }

        $this->emit('applyAdvancedFilters', $cleaned);
    }

    public function resetFilters()
    {
        $this->activeFilters  = [];
        $this->filterValues   = [];
        $this->showFilterMenu = false;

        $this->emit('resetFarmerTable');
    }

    public function render()
    {
        return view('livewire.farmer.advanced-farmer-filter');
    }
}
