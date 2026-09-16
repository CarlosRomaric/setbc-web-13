<?php

namespace App\Http\Livewire\Storage;

use App\Models\Year;
use App\Models\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class StorageTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'name' => 'Nom',
        'description' => 'Description',
    ];

    public array $bulkActions = [];

    protected string $tableName = 'storages';

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }


    public function exportSelected()
    {
        $queryStorage = [
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];
        
        $this->emit('openModal', 'storage.storage-excel',['queryStorage'=>$queryStorage]);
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
        if (auth()->user()->type == 'ADG') {
            return [
                Column::make('Magasin', 'name')
                    ->format(function ($value, $column, $row) {
                        return view('backend.storage.name', compact('row'));
                    })
                    ->sortable(),

                Column::make('Cooperative/Acheteur')
                    ->format(function ($value, $column, $row) {
                        return view('backend.storage.agri-buyer', compact('row'));
                    }),

                Column::make('Village')
                    ->format(function ($value, $column, $row) {
                        return $row->town;
                    }),

                /*
                Column::make('Qté en stock Café (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CafeStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Qté en stock Cacao (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CacaoStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                    */

            ];
        } else {
            return [
                Column::make('Magasin', 'name')
                    ->format(function ($value, $column, $row) {
                        return view('backend.storage.name', compact('row'));
                    })
                    ->sortable(),
                Column::make('Cooperative/Acheteur')
                    ->format(function ($value, $column, $row) {
                        return view('backend.storage.agri-buyer', compact('row'));
                    }),
                Column::make('Village')
                    ->format(function ($value, $column, $row) {
                        return $row->town;
                    }),
                /*
                Column::make('Qté en stock Café (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CafeStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Qté en stock Cacao (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CacaoStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                    */
                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        $nameTwo = "";
                        $linkTwo = "";
                        //$nameFour = "Reclamation";
                        //$linkFour = "storage.reclamation-storage";
                        if (Gate::check('MAGASIN EDITION')) {

                            if (Gate::check('MAGASIN LISTE')) {
                                //$nameTwo = "Détails";
                                //$linkTwo = route('backend.storage.show', ['storage' => $row->id]);;
                            }

                            $nameOne = "Modifier";
                            return view('backend.storage.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'row'));
                        }
                        return null;
                    })
            ];
        }
    }

    public function query(): Builder
    {


        if (auth()->user()->type == "DELEGATION") {
            return Storage::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) {
                    $query->where('delegation_id', '=', auth()->user()->delegation_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('name', 'like', '%' . $search . '%');
                    $query->orWhere('description', 'like', '%' . $search . '%');
                    $query->orWhereHas('agribusiness', function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%');
                        $query->orWhere('sigle', 'like', '%' . $search . '%');
                        $query->orWhere('address', 'like', '%' . $search . '%');
                        $query->orWhere('address', 'like', '%' . $search . '%');
                        $query->orWhere('created_year', 'like', '%' . $search . '%');
                    });
                    $query->orWhereHas('buyer', function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%');
                        $query->orWhere('lastname', 'like', '%' . $search . '%');
                        $query->orWhere('firstname', 'like', '%' . $search . '%');
                        $query->orWhere('phone', 'like', '%' . $search . '%');
                        $query->orWhere('address', 'like', '%' . $search . '%');
                        $query->orWhere('created_year', 'like', '%' . $search . '%');
                        $query->orWhere('type', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });;
        }

        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {
            return Storage::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                        $subquery->where('name', 'like', '%' . $search . '%');
                        $subquery->orWhere('description', 'like', '%' . $search . '%');
                        $subquery->orWhereHas('agribusiness', function ($query) use ($search) {
                            $query->where('name', 'like', '%' . $search . '%');
                            $query->orWhere('sigle', 'like', '%' . $search . '%');
                            $query->orWhere('address', 'like', '%' . $search . '%');
                            $query->orWhere('address', 'like', '%' . $search . '%');
                            $query->orWhere('created_year', 'like', '%' . $search . '%');
                        });
                        $subquery->orWhereHas('buyer', function ($query) use ($search) {
                            $query->where('name', 'like', '%' . $search . '%');
                            $query->orWhere('lastname', 'like', '%' . $search . '%');
                            $query->orWhere('firstname', 'like', '%' . $search . '%');
                            $query->orWhere('phone', 'like', '%' . $search . '%');
                            $query->orWhere('address', 'like', '%' . $search . '%');
                            $query->orWhere('created_year', 'like', '%' . $search . '%');
                            $query->orWhere('type', 'like', '%' . $search . '%');
                        });
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "AUTRES") {
            return Storage::query()
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('name', 'like', '%' . $search . '%');
                    $query->orWhere('description', 'like', '%' . $search . '%');
                    $query->orWhereHas('agribusiness', function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%');
                        $query->orWhere('sigle', 'like', '%' . $search . '%');
                        $query->orWhere('address', 'like', '%' . $search . '%');
                        $query->orWhere('address', 'like', '%' . $search . '%');
                        $query->orWhere('created_year', 'like', '%' . $search . '%');
                    });
                    $query->orWhereHas('buyer', function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%');
                        $query->orWhere('lastname', 'like', '%' . $search . '%');
                        $query->orWhere('firstname', 'like', '%' . $search . '%');
                        $query->orWhere('phone', 'like', '%' . $search . '%');
                        $query->orWhere('address', 'like', '%' . $search . '%');
                        $query->orWhere('created_year', 'like', '%' . $search . '%');
                        $query->orWhere('type', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        // Profil non reconnu (type vide ou non géré) : n'afficher aucun magasin
        return Storage::query()->whereRaw('1 = 0');
    }
}
