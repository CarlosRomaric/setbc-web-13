<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;

class AdvancedPurchaseFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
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
        'resetAdvancedFilters' => 'resetFilters',
    ];

    public function updatedActiveFilters($value, $key)
    {
        if (!in_array($key, $value)) {
            // Si le filtre est décoché, supprimer sa valeur
            unset($this->filterValues[$key]);
        }
    }

    public function addFilter($filterKey)
    {
        if (!in_array($filterKey, $this->activeFilters)) {
            $this->activeFilters[] = $filterKey;
            $this->filterValues[$filterKey] = '';
        }
    }

    public function removeFilter($filterKey)
    {
        $this->activeFilters = array_diff($this->activeFilters, [$filterKey]);
        unset($this->filterValues[$filterKey]);
    }

    public function applyFilters()
    {
        $this->emit('applyAdvancedFilters', $this->filterValues);
    }

    public function resetFilters()
    {
        $this->activeFilters = [];
        $this->filterValues = [];
    }

    public function render()
    {
        return view('livewire.purchase.advanced-purchase-filter');
    }
}