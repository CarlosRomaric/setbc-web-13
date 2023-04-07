<?php

namespace App\Http\Livewire\Plot;

use App\Models\Plot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PlotTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'plots';

  
    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function destroySelected()
    {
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
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Producteur', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.plot.name', compact('row'));
                })
                ->sortable(),
            Column::make('Superficie (Ha)', 'area')
                ->sortable(),
            Column::make('Année de création', 'created_year')
                ->sortable(),
            Column::make('Spéculation', 'id')
                ->format(function ($value, $column, $row) {
                    return $row->culture ? $row->culture->name : "-";
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    if (Gate::check('PARCELLE EDITION') || Gate::check('PARCELLE DETAIL')) {
                        $nameOne = "";
                        $linkOne = "";
                        $nameTwo = "";
                        $linkTwo = "";
                        $nameThree = "";
                        $linkThree = "";
                        if (Gate::check('PARCELLE EDITION')) {
                            $nameOne = "Modifier";
                        }

                        if (Gate::check('PARCELLE DETAIL')) {
                            $nameTwo = "Détail";
                            $linkTwo = route('backend.plots.show', ['plot' => $value]);
                        }

                        return view('backend.plot.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        return Plot::query()
            ->with('farmer', 'culture')
            ->latest('created_at')
            ->retrievingFromFarmer()
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('area', 'like', '%'.$search.'%');
                $query->orWhere('created_year', 'like', '%'.$search.'%');
                $query->orWhereHas('farmer', function ($q) use ($search) {
                    $q->where('identifier', 'like', '%'.$search.'%');
                    $q->where('lastname', 'like', '%'.$search.'%');
                    $q->orWhere('firstname', 'like', '%'.$search.'%');
                    $q->orWhere('civility', 'like', '%'.$search.'%');
                    $q->orWhere('phone', 'like', '%'.$search.'%');
                    $q->orWhere('birthday', 'like', '%'.$search.'%');
                    $q->orWhere('birth_place', 'like', '%'.$search.'%');
                    $q->orWhere('residence', 'like', '%'.$search.'%');
                    $q->orWhere('delegation', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('culture', function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%');
                    $q->orWhere('description', 'like', '%'.$search.'%');
                });
            });
    }
}
