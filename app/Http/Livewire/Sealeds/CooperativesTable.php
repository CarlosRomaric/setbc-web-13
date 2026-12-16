<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;

class CooperativesTable extends BaseTable
{
    public $perPage = 25;

    protected function perPageOptions(): array
    {
        return [25, 50, 100];
    }

    protected function columns(): array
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
            // L'ancienne version lisait la colonne à la place de la ligne
            // (format($value, $row)) : elle affichait toujours « Aucune plage ».
            Column::make('Plages de Scellés')
                ->format(function ($value, $column, $row) {
                    $rangesCount = 0;

                    if ($row->reference) {
                        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $row->reference)
                            ->withCount('sealedRanges')
                            ->first();
                        $rangesCount = $mapping ? $mapping->sealed_ranges_count : 0;
                    }

                    return $rangesCount > 0
                        ? view('tables.cells.badge', ['variant' => 'success', 'text' => $rangesCount.' plage(s)'])
                        : view('tables.cells.badge', ['variant' => 'secondary', 'text' => 'Aucune plage']);
                }),
            Column::make('Actions')
                ->format(fn ($value, $column, $row) => view('backend.sealeds.actions', compact('row'))),
        ];
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $query = Agribusiness::query();

        if ($user->isDelegation() || $user->isAdmin()) {
            // Les coopératives de la délégation, ou à défaut du département.
            if ($user->delegation_id) {
                $query->where('delegation_id', $user->delegation_id);
            } elseif ($user->departement_id) {
                $query->where('departement_id', $user->departement_id);
            }
        } elseif (! $user->isDeveloper()) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }
}
