<?php

namespace App\Http\Livewire\Reclamation;

use Carbon\Carbon;
use Livewire\Component;
use App\Models\Reclamation;

use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class ReclamationTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
    ];

    protected string $tableName = 'reclamations';


    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([

                ]),
            'end_date' => Filter::make('Date de fin')
                ->date([

                ])
        ];
    }

    public function columns(): array
    {
        return [
            Column::make('reference')
            ->format(function ($value, $column, $row) {
                return $row->reference;
            }),

            Column::make('canal')
            ->format(function ($value, $column, $row) {
                return $row->canal;
            }),

            Column::make('Initateur')
            ->format(function ($value, $column, $row) {
                return $row->initiator;
            }),

            Column::make('Contact')
            ->format(function ($value, $column, $row) {
                return $row->phone;
            }), 

            Column::make('email')
            ->format(function($value, $column, $row) {
                return $row->email;
            }),

            Column::make('Type de reclamation')
            ->format(function($value, $column, $row) {
                return $row->reclamation_type;
            }),

            Column::make('Statut')
            ->format(function($value, $column, $row) {
                return $row->statut;
            }),

            Column::make('Actions')
            ->format(function($value, $column, $row) {
                $nameOne = ""; 
                $linkOne = "";
                $nameTwo = "";
                $linkTwo = "";
                $nameThree = "";
                $linkThree = "";
                $nameOne = "Consulter";
              
                $linkOne = "reclamation.reclamation-show";
                
                return view('backend.reclamation.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'row'));
            })
        ];
    }
    

    public function query():Builder
    {
        $query = Reclamation::query()
        ->orderByDesc('created_at')
        ->when($this->getFilter('search'), function ($query, $search) {
            $query->where('initiator', 'like', '%' . $search . '%')
                ->orWhere('email', 'like', '%' . $search . '%')
                ->orWhere('phone', 'like', '%' . $search . '%')
                ->orWhere('reclamation_type', 'like', '%' . $search . '%')
                ->orWhere('description', 'like', '%' . $search . '%')
                ->orWhere('statut', 'like', '%' . $search . '%');
        })->when($this->getFilter('start_date'), function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
        ->when($this->getFilter('end_date'), function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        });

        return $query;
       
    }

  
}
