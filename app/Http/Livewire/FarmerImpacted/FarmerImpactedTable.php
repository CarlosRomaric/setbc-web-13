<?php

namespace App\Http\Livewire\FarmerImpacted;

use App\Models\Year;
use Livewire\Component;
use App\Models\Purchase;
use Dflydev\DotAccessData\Data;
use App\Actions\GetSelectedYear;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class FarmerImpactedTable extends DataTableComponent
{
    use LivewireAlert;
    public $year;

    protected $listeners = ['refreshList' => 'query'];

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


                // Column::make('Cooperative',)
                //     ->format(function ($value, $column, $row) {

                //         return $row->agribusiness->name;
                //     }),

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

    public function query()
    {
        $this->year = (new GetSelectedYear())->run();
        $year = Year::find($this->year->id);
        $user = auth()->user();

        $startDate = $year->year_start_at;
        $endDate = date('Y-m-d'); // ou $year->year_end_at si vous voulez la fin de l'année

        $baseQuery =  Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->select('farmer_id')
            ->groupBy('farmer_id');

        return $baseQuery;
    }
}
