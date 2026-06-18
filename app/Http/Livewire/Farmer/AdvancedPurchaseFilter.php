<?php

namespace App\Http\Livewire\Farmer;

use Livewire\Component;

class AdvancedPurchaseFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
    public $showFilterMenu = false;
    public $availableFilters = [
        'reference'         => 'Référence d\'achat',
        'type_achat'        => 'Type d\'achat',
        'periode'           => 'Période (dates)',
        'delegue_nom'       => 'Nom du délégué',
        'delegue_prenom'    => 'Prénom du délégué',
        'delegue_telephone' => 'Téléphone délégué',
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
        $cleanedFilterValues = $this->filterValues;

        if (isset($cleanedFilterValues['delegue_telephone'])) {
            $cleanedFilterValues['delegue_telephone'] = preg_replace('/[^0-9]/', '', $cleanedFilterValues['delegue_telephone']);
        }

        if (isset($cleanedFilterValues['periode']) && is_array($cleanedFilterValues['periode'])) {
            $start = $cleanedFilterValues['periode']['start'] ?? null;
            $end   = $cleanedFilterValues['periode']['end'] ?? null;

            if ($start && $end && $start > $end) {
                $cleanedFilterValues['periode'] = ['start' => $end, 'end' => $start];
            }
        }

        $this->emit('applyAdvancedFilters', $cleanedFilterValues);
    }

    public function resetFilters()
    {
        $this->activeFilters  = [];
        $this->filterValues   = [];
        $this->showFilterMenu = false;

        $this->emit('resetPurchaseTable');
    }

    public function render()
    {
        return view('livewire.farmer.advanced-purchase-filter');
    }
}
