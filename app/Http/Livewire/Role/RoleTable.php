<?php

namespace App\Http\Livewire\Role;

use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class RoleTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        //'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'roles';

    public function exportSelected()
    {

    }

    public function destroySelected()
    {
        // ⚠️ Le bouton est désactivé, mais la méthode reste appelable par un
        // message Livewire : sans garde, tout compte qui voit la liste supprimait
        // n'importe quelle ligne (contre-revue appsec du second facteur).
        abort_unless(Gate::allows('ROLE SUPPRESSION'), 403);

        if ($this->selectedKeys() < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

        } else {
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                // Ni le rôle NOVA ni la permission NOVA ACCES (noms réservés).
                ->whereNotIn('name', [\App\Support\NovaAccess::ROLE, \App\Support\NovaAccess::PERMISSION])
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Nom', 'name')
                ->sortable(),
            Column::make('Crée le', 'created_at')
                ->format(function($value, $column, $row) {
                    return date('d-m-Y',strtotime($value));
                })
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    if (Gate::check('ROLE EDITION') || Gate::check('ROLE ASSIGN PERMISSION')) {
                        if (Gate::check('ROLE EDITION')) {
                            $nameOne = "Modifier";
                            $linkOne = "";
                        }

                        if (Gate::check('ROLE ASSIGN PERMISSION')) {
                            $nameTwo = "Permissions";
                            $linkTwo = route('backend.roles.permission', ['role' => $value]);
                        }

                        return view('backend.role.actions',
                            compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'row'));
                    } else {
                        return null;
                    }
                })
        ];
    }

    public function query(): Builder
    {
        return Role::query()
            ->orderBy('name')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('name', 'like', '%'.$search.'%');
            });
    }

    public function edit(Role $role)
    {
        $this->emit('roleEditEvent', $role);
    }
}
