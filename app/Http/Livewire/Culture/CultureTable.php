<?php

namespace App\Http\Livewire\Culture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Culture;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class CultureTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom de la spéculation',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'cultures';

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
            Column::make('Nom de la spéculation', 'name')
                ->sortable(),
            Column::make('TOTAL ACHETÉ')
                ->format(function ($value, $column, $row) {

                    return 0;
                }),
            Column::make('EN COURS DE RECEPTION')
                ->format(function ($value, $column, $row) {

                    return 0;
                }),
            Column::make('RÉCEPTIONNÉ')
                ->format(function ($value, $column, $row) {

                    return 0;
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('SPECULATION EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.culture.actions', compact('nameOne', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        return Culture::query()->orderBy('name');
    }
}
