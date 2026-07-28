<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;

class AdvancedPurchaseFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
    public $showFilterMenu = false;
    public $availableFilters = [
        'reference' => 'Référence d\'achat',
        'type_achat' => 'Type d\'achat',
        'canal_paiement' => 'Canal de paiement',
        'periode' => 'Période (dates)',
        'delegue_nom' => 'Nom du délégué',
        'delegue_prenom' => 'Prénom du délégué',
        'delegue_telephone' => 'Téléphone délégué',
        'producteur_nom' => 'Nom du producteur',
        'producteur_prenom' => 'Prénom du producteur',
        'producteur_telephone' => 'Téléphone producteur',
    ];

    protected $listeners = [
        'resetAdvancedFilters' => 'resetFilters',
    ];

    public function addFilter($filterKey)
    {
        if (!in_array($filterKey, $this->activeFilters) && count($this->activeFilters) < 4) {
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
        // Nettoyer les valeurs de téléphone pour ne conserver que les chiffres
        $cleanedFilterValues = $this->filterValues;

        if (isset($cleanedFilterValues['delegue_telephone'])) {
            $cleanedFilterValues['delegue_telephone'] = preg_replace('/[^0-9]/', '', $cleanedFilterValues['delegue_telephone']);
        }

        if (isset($cleanedFilterValues['producteur_telephone'])) {
            $cleanedFilterValues['producteur_telephone'] = preg_replace('/[^0-9]/', '', $cleanedFilterValues['producteur_telephone']);
        }

        // Valider la période (date de début <= date de fin)
        if (isset($cleanedFilterValues['periode']) && is_array($cleanedFilterValues['periode'])) {
            $start = $cleanedFilterValues['periode']['start'] ?? null;
            $end = $cleanedFilterValues['periode']['end'] ?? null;
            
            // Si les deux dates sont remplies mais start > end, on inverse
            if ($start && $end && $start > $end) {
                $cleanedFilterValues['periode'] = [
                    'start' => $end,
                    'end' => $start
                ];
            }
        }

        $this->emit('applyAdvancedFilters', $cleanedFilterValues);
    }

    public function refreshQuery()
    {
        $this->emit('refreshList');
    }

    public function resetFilters()
    {

        $this->activeFilters = [];
        $this->filterValues = [];
        $this->showFilterMenu = false;

        // Émettre un événement pour réinitialiser le composant PurchaseTable
        $this->emit('resetPurchaseTable');
    }

    public function render()
    {
        return view('livewire.purchase.advanced-purchase-filter');
    }
}
