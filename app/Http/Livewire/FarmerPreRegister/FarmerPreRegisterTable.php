<?php

namespace App\Http\Livewire\FarmerPreRegister;

use Log;

use App\Models\User;
use App\Models\Farmer;
use App\Actions\GetSelectedYear;
use Dflydev\DotAccessData\Data;
use Livewire\Component;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;


class FarmerPreRegisterTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $bulkActions = [
        // 'exportSelected' => 'Exporter en EXCEL',

    ];

    protected string $tableName = 'farmers';


    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }



    public function columns(): array
    {
        return [
            Column::make('Date',)
                ->format(function ($value, $column, $row) {
                    return date('d-m-Y', strtotime($row->created_at));
                }),
            Column::make('Matricule', 'identifier')
                ->format(function ($value, $column, $row) {
                    return $row->identifier;
                }),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.fullname', compact('row'));
                }),


            Column::make('Contact 1', 'phone')
                ->format(function ($value, $column, $row) {
                    return ($row->phone) ? $row->phone : '';
                }),

            Column::make('Contact 2', 'other_phone')
                ->format(function ($value, $column, $row) {
                    return ($row->other_phone) ? $row->other_phone : '';
                }),

            Column::make('Délégation')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.department', compact('row'));
                }),

            Column::make('Localité', 'residence')
                ->format(function ($value, $column, $row) {
                    return $row->residence;
                })
                ->sortable(),

            Column::make('Délégué', 'lastname')
                ->format(function ($value, $column, $row) {
                    $delegue = User::find($row->birth_place);
                    return ($delegue) ? $delegue->firstname . ' ' . $delegue->lastname : '';
                }),

            Column::make('Cooperative',)
                ->format(function ($value, $column, $row) {

                    return $row->agribusiness->name;
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {

                    return null;
                })
        ];
    }


    public function query(): Builder
    {
        if (auth()->user()->type == "DELEGATION") {
            return Farmer::where('kyc', '=', '-2')
                ->query()
                ->with('purchases', "agribusiness")
                ->whereHas('purchases', function ($query) {
                    $query->whereHas('user', function ($query) {
                        $query->whereHas('agribusiness', function ($query) {
                            $query->where('delegation_id', '=', auth()->user()->delegation_id);
                        });
                    });
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('identifier', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%')
                        ->orWhere(function ($query) use ($search) {
                            $query->where('civility', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%')
                                ->orWhere('lastname', 'like', '%' . $search . '%');
                        });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->isDeveloper()) {
            $searchTerm = $this->getFilter('search');
            return Farmer::where('kyc', '=', '-2')

                ->with("agribusiness")
                ->when($searchTerm, function ($query, $search) {
                    $query->where('identifier', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%')
                        ->orWhere(function ($query) use ($search) {
                            $query->where('civility', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%')
                                ->orWhere('lastname', 'like', '%' . $search . '%');
                        });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->isAdmin()) {


            $users_id = User::where('type', 'DELEGUE')->get()->pluck('id');

            return Farmer::where('kyc', '=', '-2')
                ->with('agribusiness')
                ->whereHas('purchases', function ($query) use ($users_id) {
                    $query->whereHas('user', function ($query) use ($users_id) {
                        $query->whereIn('id', $users_id);
                    });
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('identifier', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%')
                        ->orWhere(function ($query) use ($search) {
                            $query->where('civility', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%')
                                ->orWhere('lastname', 'like', '%' . $search . '%');
                        });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        $agribusinessId = auth()->user()->agribusiness()->first()->id;

        return Farmer::where('kyc', '=', '-2')
            ->whereHas('purchases', function ($query) use ($agribusinessId) {
                $query->whereHas('user', function ($query) use ($agribusinessId) {
                    $query->where('agribusiness_id', $agribusinessId);
                });
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('identifier', 'like', '%' . $search . '%')
                    ->orWhere('phone', 'like', '%' . $search . '%')
                    ->orWhere(function ($query) use ($search) {
                        $query->where('civility', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%');
                    });
            })
            ->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }
}
