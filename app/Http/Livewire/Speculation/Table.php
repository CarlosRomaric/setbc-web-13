<?php

namespace App\Http\Livewire\Speculation;

use App\Models\Speculation;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class Table extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    public function exportSelected()
    {
        $querySpeculation = $this->query();
        $this->emit('openModal', 'speculation.speculation-excel', ['querySpeculation' => $querySpeculation]);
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

    public function destroySelected()
    {
        // Sans bouton, mais appelable par un message Livewire : l'ancienne
        // version supprimait sans aucun contrôle de droit.
        abort_unless(Gate::allows('SPECULATION SUPPRESSION'), 403);

        if (count($this->selectedIds()) < 1) {
            $this->alert('success', 'Veuillez sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '400',
            ]);
        } else {
            $this->selectedRowsQuery()->delete();
            $this->resetBulk();
        }
    }

    protected function columns(): array
    {
        return [
            // La table n'a pas de colonne « name » : l'ancienne recherche et
            // l'ancien tri visaient une colonne inexistante.
            Column::make('Nom', 'speculation_name')->searchable(),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    // La vue s'appelle backend.speculation.actions : l'ancien nom
                    // (« speculations ») faisait planter la liste pour qui avait le droit.
                    if (Gate::check('SPECULATION EDITION')) {
                        $nameOne = 'Modifier';

                        return view('backend.speculation.actions', compact('nameOne', 'row'));
                    }

                    return null;
                }),
        ];
    }

    protected function query(): Builder
    {
        return Speculation::query();
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('speculation_name');
    }
}
