<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;

class AssignedSealedsTable extends BaseTable
{
    public $agribusinessId;
    public $agribusinessReference;

    /** La coopérative affichée est fixée par la page : le navigateur ne la change pas. */
    protected array $locked = ['agribusinessId', 'agribusinessReference'];

    public $perPage = 50;

    protected $listeners = ['refreshDatatable' => '$refresh'];

    public function mount($agribusinessId = null, $agribusinessReference = null): void
    {
        $this->agribusinessId = $agribusinessId;
        $this->agribusinessReference = $agribusinessReference;
    }

    protected function perPageOptions(): array
    {
        return [25, 50, 100];
    }

    protected function columns(): array
    {
        return [
            Column::make('Début de Plage', 'start_range')
                ->sortable()
                ->searchable()
                ->format(fn ($value) => view('tables.cells.code', ['value' => $value])),
            Column::make('Fin de Plage', 'end_range')
                ->sortable()
                ->searchable()
                ->format(fn ($value) => view('tables.cells.code', ['value' => $value])),
            Column::make('Date d\'ajout', 'created_at')
                ->sortable()
                ->format(fn ($value) => $value ? $value->format('d/m/Y H:i') : '-'),
            Column::make('Actions')
                ->format(fn ($value, $column, $row) => view('backend.sealeds.assigned-actions', compact('row'))),
        ];
    }

    protected function query(): Builder
    {
        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $this->agribusinessReference)
            ->first();

        if (! $mapping) {
            return AgribusinessSealedRange::query()->whereRaw('1 = 0');
        }

        return AgribusinessSealedRange::query()
            ->where('agribusiness_delegation_mapping_id', $mapping->id);
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('start_range', 'asc');
    }
}
