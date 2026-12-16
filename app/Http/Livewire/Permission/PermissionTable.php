<?php

namespace App\Http\Livewire\Permission;

use App\Models\Permission;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class PermissionTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    public function exportSelected()
    {
    }

    public function destroySelected()
    {
        // ⚠️ Le bouton est désactivé, mais la méthode reste appelable par un
        // message Livewire : sans garde, tout compte qui voit la liste supprimait
        // n'importe quelle ligne (contre-revue appsec du second facteur).
        abort_unless(Gate::allows('PERMISSION SUPPRESSION'), 403);

        if (count($this->selectedIds()) < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
        } else {
            $this->selectedRowsQuery()
                // Ni le rôle NOVA ni la permission NOVA ACCES (noms réservés).
                ->whereNotIn('name', [\App\Support\NovaAccess::ROLE, \App\Support\NovaAccess::PERMISSION])
                ->delete();
        }

        $this->resetBulk();
    }

    protected function columns(): array
    {
        return [
            Column::make('Nom', 'name')
                ->sortable()
                ->searchable(),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (Gate::check('PERMISSION EDITION')) {
                        $nameOne = 'Modifier';

                        return view('backend.permission.actions', compact('nameOne', 'row'));
                    }

                    return null;
                }),
        ];
    }

    protected function query(): Builder
    {
        return Permission::query();
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
