<?php

namespace App\Http\Livewire\Year;

use App\Models\OperationsDelegate;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class OperationDelegateTable extends BaseTable
{
    public $year;

    /** La campagne est fixée par la page. */
    protected array $locked = ['year'];

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
        ];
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
        $startDate = Carbon::parse($this->year->year_start_at);
        $endDate = Carbon::parse($this->year->year_end_at);

        return OperationsDelegate::query()
            ->with('initiator', 'delegue')
            ->whereHas('initiator', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            })
            ->whereBetween('created_at', [$startDate, $endDate]);
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('created_at', 'DESC');
    }
}
