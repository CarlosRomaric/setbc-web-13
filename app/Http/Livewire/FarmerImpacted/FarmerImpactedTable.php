<?php

namespace App\Http\Livewire\FarmerImpacted;

use App\Models\Year;
use App\Models\Farmer;
use Livewire\Component;
use App\Models\Purchase;
use Dflydev\DotAccessData\Data;
use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class FarmerImpactedTable extends DataTableComponent
{
    use LivewireAlert;
    public $year;

    protected $listeners = ['refreshList' => 'query'];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',

    ];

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
        $queryFarmerImpacted = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
            'yearId' => $this->year->id,
        ];

        $this->emit('openModal', 'farmer-impacted.farmer-impacted-excel', ['queryFarmerImpacted' => $queryFarmerImpacted]);
    }

    public function columns(): array
    {
        if (in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $data = [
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

                Column::make('Contact', 'phone')
                    ->format(function ($value, $column, $row) {
                        return ($row->phone) ? implode(' ', str_split($row->phone, 2)) : '';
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



                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        $nameOne = "";
                        $linkOne = "";
                        $nameTwo = "";
                        $linkTwo = "";
                        $nameThree = "";
                        $linkThree = "";
                        $nameFour = "";
                        $linkFour = "";
                        $nameFive = "";
                        $linkFive = "";

                        $nameFive = "Visualiser";

                        $linkFive = $linkFive;
                        return view('backend.farmer.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'nameFour', 'linkFour', 'nameFive', 'linkFive',  'row'));

                        return null;
                    })
            ];
        } else {
            $data = [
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

                Column::make('Contact', 'phone')
                    ->format(function ($value, $column, $row) {
                        return ($row->phone) ? implode(' ', str_split($row->phone, 2)) : '';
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


                Column::make('Cooperative',)
                    ->format(function ($value, $column, $row) {

                        return $row->agribusiness->name ?? 'N/A';
                    }),

                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        $nameOne = "";
                        $linkOne = "";
                        $nameTwo = "";
                        $linkTwo = "";
                        $nameThree = "";
                        $linkThree = "";
                        $nameFour = "";
                        $linkFour = "";
                        $nameFive = "";
                        $linkFive = "";

                        $nameFive = "Visualiser";

                        $linkFive = $linkFive;
                        return view('backend.farmer.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'nameFour', 'linkFour', 'nameFive', 'linkFive',  'row'));

                        return null;
                    })
            ];
        }



        return $data;
    }

    // public function query()
    // {
    //     $this->year = (new GetSelectedYear())->run();
    //     $year = Year::find($this->year->id);

    //     $startDate = $year->year_start_at;
    //     $endDate = date('Y-m-d'); // ou $year->year_end_at si vous voulez la fin de l'année

    //     $farmerIds = Purchase::whereBetween('created_at', [$startDate, $endDate])
    //         ->select('farmer_id')
    //         ->distinct()
    //         ->pluck('farmer_id');

    //     $baseQuery = Farmer::query()
    //         ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
    //         ->whereIn('farmers.id', $farmerIds)
    //         ->select([
    //             'farmers.*',
    //             'delegations.delegation_name as delegation_name'
    //         ])
    //         ->when($this->getFilter('search'), function ($query, $search) {
    //             $query->where('farmers.identifier', 'like', '%' . $search . '%')
    //                 ->orWhere('farmers.phone', 'like', '%' . $search . '%')
    //                 ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
    //                 ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
    //                 ->orWhere('farmers.residence', 'like', '%' . $search . '%')
    //                 ->orWhere('delegations.delegation_name', 'like', '%' . $search . '%');
    //         });

    //     return $baseQuery;
    // }

    public function query()
    {
        $user = auth()->user();
        $this->year = (new GetSelectedYear())->run();
        $year = Year::find($this->year->id);

        $startDate = $year->year_start_at;
        $endDate = date('Y-m-d');

        // Sous-requête pour les farmers avec achats
        $farmerSubquery = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->select('farmer_id')
            ->distinct();

        $baseQuery = Farmer::query()
            ->with(['agribusiness'])
            ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
            ->whereIn('farmers.id', $farmerSubquery)
            ->select([
                'farmers.*',
                'delegations.delegation_name as delegation_name'
            ])->orderBy('created_at', 'desc');

        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }

        return $baseQuery->when($this->getFilter('search'), function ($query, $search) {
            $query->where(function ($q) use ($search) {
                $q->where('farmers.identifier', 'like', '%' . $search . '%')
                    ->orWhere('farmers.phone', 'like', '%' . $search . '%')
                    ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                    ->orWhere('delegations.delegation_name', 'like', '%' . $search . '%');
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('farmers.created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('farmers.created_at', '<=', $endDate);
            });
        });
    }
}
