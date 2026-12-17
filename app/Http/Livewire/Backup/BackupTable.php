<?php

namespace App\Http\Livewire\Backup;

use App\Models\Backup;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class BackupTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    protected function filters(): array
    {
        $serials = Backup::query()
            ->whereNotNull('device_serial')
            ->distinct()
            ->orderBy('device_serial')
            ->pluck('device_serial')
            ->mapWithKeys(fn ($s) => [$s => $s])
            ->toArray();

        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
            // Seule une valeur de la liste passe (Filter::sanitize) ; « Tous » est l'option vide.
            Filter::select('device_serial', 'N° série du terminal', $serials)
                ->apply(fn (Builder $query, $serial) => $query->where('device_serial', $serial)),
        ];
    }

    protected function columns(): array
    {
        return [
            Column::make('Date', 'created_at')
                ->format(fn ($value) => optional($value)->format('d/m/Y H:i'))
                ->sortable(),
            Column::make('Délégué')
                ->format(function ($value, $column, $row) {
                    if (! $row->user) {
                        return '—';
                    }

                    $name = trim(($row->user->lastname ?? '').' '.($row->user->firstname ?? ''));

                    return $name !== '' ? $name : ($row->user->name ?? '—');
                }),
            Column::make('Coopérative')
                ->format(fn ($value, $column, $row) => $row->agribusiness
                    ? view('tables.cells.stacked', ['title' => $row->agribusiness->sigle ?? '—', 'subtitle' => $row->agribusiness->reference])
                    : '—'),
            Column::make('Délégation régionale')
                ->format(fn ($value, $column, $row) => optional(optional($row->agribusiness)->delegation)->delegation_name ?: '—'),
            Column::make('Fichier', 'filename')
                ->format(fn ($value, $column, $row) => view('tables.cells.stacked', [
                    'title' => $value,
                    'subtitle' => $row->human_size ?? '—',
                    'icon' => 'fa-file-code-o',
                ]))
                ->sortable(),
            Column::make('N° série', 'device_serial')
                ->format(fn ($value) => view('tables.cells.mono', ['value' => $value]))
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(fn ($value, $column, $row) => view('backend.backup.actions', ['row' => $row])),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $q) use ($like) {
            $q->where('device_serial', 'like', $like)
                ->orWhere('label', 'like', $like)
                ->orWhere('filename', 'like', $like)
                ->orWhereHas('user', fn (Builder $u) => $u
                    ->where('lastname', 'like', $like)
                    ->orWhere('firstname', 'like', $like)
                    ->orWhere('reference', 'like', $like))
                ->orWhereHas('agribusiness', fn (Builder $a) => $a->where('sigle', 'like', $like));
        });
    }

    protected function query(): Builder
    {
        return Backup::query()->with(['user', 'agribusiness.delegation', 'delegation']);
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
