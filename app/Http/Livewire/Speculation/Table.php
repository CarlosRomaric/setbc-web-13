<?php

namespace App\Http\Livewire\Speculation;

use App\Models\Speculation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class Table extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
    ];

    public array $bulkActions = [
        //'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'speculations';

    public function exportSelected()
    {
        $querySpeculation = $this->query();
        $this->emit('openModal', 'speculation.speculation-excel',['querySpeculation'=>$querySpeculation]);

        //return Excel::download(new ExportExcel($this->query()->get()), 'document-speculation'.date('d-m-Y-H-m').'.xlsx');
    }

    public function filters():array 
    {
        return [
            'start_date'=>Filter::make('Date de début')
                                ->date([
                                    
                                ]),
            'end_date'=>Filter::make('Date de fin')
                              ->date([
                                
                            ])
        ];
    }


    public function destroySelected()
    {
        if (count($this->selectedKeys()) < 1) {
            $this->alert('success', 'Veuillez sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '400',
            ]);

        } else {
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
            $this->resetAll();
        }
    }

    public function columns(): array
    {
        return [
            Column::make('Nom', 'speculation_name'),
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
                        return view('backend.speculations.actions', compact('nameOne', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        return Speculation::query()->orderByDesc('name')
        ->when($this->getFilter('search'), function($query, $search){
            $query->where('name','like','%'.$search.'%');
        })->when($this->getFilter('start_date'), function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
        ->when($this->getFilter('end_date'), function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        });

    }
}
