<?php

namespace App\Http\Livewire\OperationDelegate;

use App\Models\OperationsDelegate;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;

class OperationDelegateTable extends BaseTable
{
    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryOperationDelegates = [
            'search' => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'operation-delegate.operation-delegate-excel', ['queryOperationDelegates' => $queryOperationDelegates]);
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Libellé' => $row->libelle,
                'Initiateur' => $row->initiator->lastname.' '.$row->initiator->firstname,
                'Délégué' => $row->delegue->firstname.'  '.$row->delegue->lastname,
                'Montant (FCFA)' => $row->amount,
                'Date du rechargement' => date('d-m-Y H:i:s', strtotime($row->created_at)),
            ];
        }

        return $data ?: [[
            'Libellé' => '',
            'Initiateur' => '',
            'Délégué' => '',
            'Montant (FCFA)' => '',
            'Date du rechargement' => '',
        ]];
    }

    protected function columns(): array
    {
        return [
            Column::make('Libelle', 'libelle')->addClass('w-4 text-center'),
            Column::make('Initiateur', 'initiator_id')
                ->format(fn ($value, $column, $row) => $row->initiator->firstname.' '.$row->initiator->lastname),
            Column::make('Delegue', 'delegue_id')
                ->format(fn ($value, $column, $row) => $row->delegue->firstname.'  '.$row->delegue->lastname),
            Column::make('Montant (FCFA)')
                ->format(fn ($value, $column, $row) => view('backend.delegue.amount', compact('row'))),
            Column::make('Date du rechargement', 'created_at')
                ->format(fn ($value) => date('d-m-Y H:m:i', strtotime($value))),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
        ];
    }

    /**
     * Groupé : l'ancienne recherche, faite de orWhere hors groupe, sortait de
     * la coopérative — un montant ou un libellé tapé montrait les opérations
     * de toutes les coopératives.
     */
    protected function applySearch(Builder $query, string $like): void
    {
        $agribusinessId = auth()->user()->agribusiness_id;

        $person = function (Builder $sub) use ($like, $agribusinessId) {
            $sub->where('agribusiness_id', $agribusinessId)
                ->where(fn (Builder $name) => $name->where('lastname', 'like', $like)->orWhere('firstname', 'like', $like));
        };

        $query->where(function (Builder $group) use ($like, $person) {
            $group->where('amount', 'like', $like)
                ->orWhere('libelle', 'like', $like)
                ->orWhereHas('initiator', $person)
                ->orWhereHas('delegue', $person);
        });
    }

    protected function query(): Builder
    {
        return OperationsDelegate::query()
            ->with('initiator', 'delegue')
            ->whereHas('initiator', fn (Builder $query) => $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id));
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('created_at', 'DESC');
    }
}
