<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\AgribusinessSealed;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class AssignedSealedsTable extends DataTableComponent
{
    public $agribusinessId;
    protected string $pageName = 'assigned-sealeds';
    protected $listeners = ['refreshDatatable' => '$refresh'];

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setSearchStatus(true)
            ->setColumnSelectStatus(true)
            ->setPerPageAccepted([25, 50, 100])
            ->setPerPage(50)
            ->setSearchPlaceholder('Rechercher par code de scellé...');
    }

    public function columns(): array
    {
        return [
            Column::make('Code', 'sealed.code')
                ->sortable()
                ->searchable()
                ->format(function($value, $column, $row) {
                    $data = '<code class="bg-gray-100 px-2 py-1 rounded">' . $value . '</code>';
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Statut', 'sealed.statut')
                ->sortable()
                ->format(function($value, $column, $row) {
                    if($value == 'USED') {
                        $data = '<span class="badge badge-success"><i class="fas fa-check"></i> Utilisé</span>';
                    } else {
                        $data = '<span class="badge badge-warning"><i class="fas fa-clock"></i> Non utilisé</span>';
                    }
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Date d\'assignation', 'assigned_at')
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
        return AgribusinessSealed::query()
            ->where('agribusiness_id', $this->agribusinessId)
            ->with(['sealed', 'assignedBy'])
            ->join('sealeds', 'agribusiness_sealeds.sealed_id', '=', 'sealeds.id')
            ->orderBy('sealeds.code', 'desc')
            ->select('agribusiness_sealeds.*');
    }
}