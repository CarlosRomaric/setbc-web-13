<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

class CooperativesTable extends DataTableComponent
{
    protected string $pageName = 'cooperatives';

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setSearchStatus(true)
            ->setColumnSelectStatus(true)
            ->setPerPageAccepted([25, 50, 100])
            ->setPerPage(25)
            ->setTableRowUrl(function($row) {
                return route('backend.sealeds.manage', ['agribusiness' => $row->id]);
            })
            ->setSearchPlaceholder('Rechercher par nom, référence ou sigle...');
    }

    public function columns(): array
    {
        return [
            Column::make('Référence', 'reference')
                ->sortable()
                ->searchable(),
            Column::make('Nom', 'name')
                ->sortable()
                ->searchable(),
            Column::make('Sigle', 'sigle')
                ->sortable()
                ->searchable(),
            Column::make('Plages de Scellés', 'sealed_ranges_count')
                ->format(function($value, $row) {
                    // Check if row and reference exist
                    if (!$row || !$row->reference) {
                        $data = '<span class="badge badge-secondary">Aucune plage</span>';
                        return view('backend.actions.html', compact('data'));
                    }

                    // Get sealed ranges count for this agribusiness
                    $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $row->reference)
                        ->with('sealedRanges')
                        ->first();

                    $rangesCount = $mapping && $mapping->sealedRanges ? $mapping->sealedRanges->count() : 0;

                    if ($rangesCount > 0) {
                        $data = '<span class="badge badge-success">' . $rangesCount . ' plage(s)</span>';
                    } else {
                        $data = '<span class="badge badge-secondary">Aucune plage</span>';
                    }
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Actions')
                ->format(function($value, $column, $row) {
                    return view('backend.sealeds.actions', compact('row'));
                }),
        ];
    }

    public function query(): Builder
    {
        $user = auth()->user();
        $query = Agribusiness::query();

        // Filter based on user role
        if ($user->isDelegation() || $user->isAdmin()) {
            // Show only cooperatives in the same delegation or department
            if ($user->delegation_id) {
                $query->where('delegation_id', $user->delegation_id);
            } elseif ($user->departement_id) {
                $query->where('departement_id', $user->departement_id);
            }
        } elseif (!$user->isDeveloper()) {
            // If not developer, delegation or conseil, show nothing
            $query->whereRaw('1 = 0');
        }
        // If developer, show all cooperatives (no filter needed)

        return $query;
    }
}