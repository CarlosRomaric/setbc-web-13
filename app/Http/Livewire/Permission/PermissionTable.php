<?php

namespace App\Http\Livewire\Permission;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Permission;
use Rappasoft\LaravelLivewireTables\Views\Filter;

class PermissionTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'permissions';

    public function exportSelected()
    {

    }

    public function destroySelected()
    {
        // ⚠️ Le bouton est désactivé, mais la méthode reste appelable par un
        // message Livewire : sans garde, tout compte qui voit la liste supprimait
        // n'importe quelle ligne (contre-revue appsec du second facteur).
        abort_unless(Gate::allows('PERMISSION SUPPRESSION'), 403);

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
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('PERMISSION EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.permission.actions', compact('nameOne', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        return Permission::query()
            ->orderByDesc('created_at')
            ->when($this->getFilter('search'), fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%'));
    }

}
