<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;

class MultiCriteriaPurchaseFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
    public $showFilterMenu = false;
    public $availableFilters = [
        'reference' => 'Référence d\'achat',
        'delegue_nom' => 'Nom du délégué',
        'delegue_prenom' => 'Prénom du délégué',
        'delegue_telephone' => 'Téléphone délégué',
        'producteur_nom' => 'Nom du producteur',
        'producteur_prenom' => 'Prénom du producteur',
        'producteur_telephone' => 'Téléphone producteur',
    ];

    protected $listeners = [
        'resetMultiCriteriaFilters' => 'resetFilters',
    ];

    public function addFilter($filterKey)
    {
        if (!in_array($filterKey, $this->activeFilters)) {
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
        $this->emit('applyMultiCriteriaFilters', $this->filterValues);
    }

    public function resetFilters()
    {
        $this->activeFilters = [];
        $this->filterValues = [];
        $this->showFilterMenu = false;
    }

    public function render()
    {
        return view('livewire.purchase.multi-criteria-purchase-filter');
    }
}