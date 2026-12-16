<?php

namespace App\Http\Livewire\Role;

use App\Models\Role;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class RoleTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    public function exportSelected()
    {
    }

    public function destroySelected()
    {
        // ⚠️ Pas de bouton, mais la méthode reste appelable par un message
        // Livewire (contre-revue appsec du second facteur).
        abort_unless(Gate::allows('ROLE SUPPRESSION'), 403);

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
            Column::make('Crée le', 'created_at')
                ->format(fn ($value) => date('d-m-Y', strtotime($value)))
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('ROLE EDITION') && ! Gate::check('ROLE ASSIGN PERMISSION')) {
                        return null;
                    }

                    $nameOne = $linkOne = $nameTwo = $linkTwo = null;

                    if (Gate::check('ROLE EDITION')) {
                        $nameOne = 'Modifier';
                        $linkOne = '';
                    }
                    if (Gate::check('ROLE ASSIGN PERMISSION')) {
                        $nameTwo = 'Permissions';
                        $linkTwo = route('backend.roles.permission', ['role' => $value]);
                    }

                    return view('backend.role.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'row'));
                }),
        ];
    }

    protected function query(): Builder
    {
        return Role::query();
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('name');
    }

    public function edit(Role $role)
    {
        $this->emit('roleEditEvent', $role);
    }
}
