<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class AssignedSealedsTable extends DataTableComponent
{
    public $agribusinessId;
    public $agribusinessReference;
    protected string $pageName = 'assigned-sealeds';
    protected $listeners = ['refreshDatatable' => '$refresh'];

    public function mount($agribusinessId = null, $agribusinessReference = null): void
    {
        $this->agribusinessId = $agribusinessId;
        $this->agribusinessReference = $agribusinessReference;
    }

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setSearchStatus(true)
            ->setColumnSelectStatus(true)
            ->setPerPageAccepted([25, 50, 100])
            ->setPerPage(50)
            ->setSearchPlaceholder('Rechercher par plage de scellés...');
    }

    public function columns(): array
    {
        return [
            Column::make('Début de Plage', 'start_range')
                ->sortable()
                ->searchable()
                ->format(function($value, $column, $row) {
                    $data = '<code class="bg-gray-100 px-2 py-1 rounded">' . $value . '</code>';
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Fin de Plage', 'end_range')
                ->sortable()
                ->searchable()
                ->format(function($value, $column, $row) {
                    $data = '<code class="bg-gray-100 px-2 py-1 rounded">' . $value . '</code>';
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Date d\'ajout', 'created_at')
                ->sortable()
                ->format(function($value, $column, $row) {
                    return $value ? $value->format('d/m/Y H:i') : '-';
                }),
            Column::make('Actions')
                ->format(function($value, $column, $row) {
                    return view('backend.sealeds.assigned-actions', compact('row'));
                }),
        ];
    }

    public function query(): Builder
    {
        // Get the delegation mapping for this agribusiness
        $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $this->agribusinessReference)
            ->first();

        if (!$mapping) {
            // Return empty query if no mapping found
            return AgribusinessSealedRange::query()->whereRaw('1 = 0');
        }

        return AgribusinessSealedRange::query()
            ->where('agribusiness_delegation_mapping_id', $mapping->id)
            ->orderBy('start_range', 'asc');
    }
}
