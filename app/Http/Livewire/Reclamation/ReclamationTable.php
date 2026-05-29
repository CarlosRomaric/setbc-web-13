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
    public $agribusiness_id;

    protected $listeners = [
        'refreshList'   => 'query',
        'getStatus',
        'triggerExport' => 'exportSelected',
    ];

    public array $bulkActions = [];

    protected string $tableName = 'reclamations';


    public function exportSelected()
    {
        $queryReclamation = [
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'reclamation.reclamation-excel',['queryReclamation'=>$queryReclamation]);
    }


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
        $dataColumns = [
            Column::make('Date de soumission', 'created_at')
            ->format(function ($value, $column, $row) {
                return $row->created_at ? Carbon::parse($row->created_at)->format('d/m/Y') : '';
            }),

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

            Column::make('Motif')
            ->format(function ($value, $column, $row) {
                return $row->motif;
            }),


            Column::make('Type de reclamation')
            ->format(function($value, $column, $row) {
                return $row->reclamation_type;
            }),

            Column::make('Statut')
            ->format(function($value, $column, $row) {
                $nameOne = "";
                $linkOne = "";
                $nameTwo = "";
                $linkTwo = "";
                $nameThree = "";
                $linkThree = "";

                $linkTwo = "reclamation.status-reclamation";
                $nameTwo = $row->statut;
                return view('backend.reclamation.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'row'));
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

        if(auth()->user()->type=="ADMINISTRATEUR" || auth()->user()->type=="AUTRES"){

            $extraColumns =  [


                Column::make('Matricule de la cooperative')
                ->format(function($value, $column, $row) {
                    return optional($row->agribusiness)->reference ?? 'N/A';
                }),


                Column::make('Sigle')
                ->format(function($value, $column, $row) {
                    return optional($row->agribusiness)->sigle ?? 'N/A';
                }),

            ];

            // Insère les nouvelles colonnes avant "Actions"
            array_splice($dataColumns, count($dataColumns) - 2, 0, $extraColumns);

        }

        return $dataColumns;
    }


    public function query():Builder
    {
        if(auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR")
        {
            $this->agribusiness_id = auth()->user()->agribusiness_id;

            $query = Reclamation::query()
            ->orderByDesc('created_at')
            ->where('agribusiness_id','=', $this->agribusiness_id)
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

        if(auth()->user()->type=="ADG")
        {
            $this->agribusiness_id = auth()->user()->agribusiness_id;

            $query = Reclamation::query()
            ->orderByDesc('created_at')
            ->where('agribusiness_id','=', $this->agribusiness_id)
            ->where('user_id','=', auth()->user()->id)
            ->where('canal', 'Chargement')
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


        if(auth()->user()->type == "ADMINISTRATEUR" || auth()->user()->type == "AUTRES")
        {
            $query = Reclamation::query()
            ->orderByDesc('created_at')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('initiator', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')
                    ->orWhere('phone', 'like', '%' . $search . '%')
                    ->orWhere('reclamation_type', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%')
                    ->orWhere('statut', 'like', '%' . $search . '%')
                    ->orWhereHas('agribusiness', function ($query) use ($search) {
                        $query->where('sigle', 'like', '%' . $search . '%')
                              ->orWhere('reference', 'like', '%' . $search . '%');
                    });

            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });

            return $query;
        }



    }


}
