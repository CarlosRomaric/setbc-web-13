<?php

namespace App\Http\Livewire\Farmer;

use Log;
use App\Models\Farmer;
use App\Models\User;

use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use App\Http\Livewire\ExportExcel\ExportExcelStreaming;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class FarmerTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        // 'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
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

    public function exportSelected()
    {

        //$queryFarmer = $this->query()->pluck('id');

        $userId = auth()->user()->id;

        $this->emit('openModal', 'farmer.farmer-excel', ['userId' => $userId]);
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {
            $year = (new GetSelectedYear())->run();

            $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

            $amount_no_push = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
            $amount_push = format_amount($row->totalPushAmountQuery($row->id));

            $data[] = [
                'Matricule' => $row->identifier,
                'Nom et prénoms' => $row->civility . ' ' . $row->lastname . ' ' . $row->firstname . ' ' . $row->phone,
                'Département/Délégation' => `$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                'Qte vendue /Quota' => $weight . ' / ' . $row->getQuotaFarmers(),
                'Montant réglé (FCFA)' => format_amount($row->totalAmountQuery($row->id)),
                'Montant réglé en PUSH / CASH (FCFA)' => $amount_push . ' / ' . $amount_no_push,

            ];
        }
        return $data;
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
            Column::make('Matricule', 'picture')
                ->format(function ($value, $column, $row) {
                    // return view('backend.farmer.picture', compact('row'));
                    return $row->identifier;
                }),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Département/Délégation')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.department', compact('row'));
                })
                ->sortable(),
            Column::make('Quantité vendue /Quota')
                ->format(function ($value, $column, $row) {
                    $year = (new GetSelectedYear())->run();

                    $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                    return $weight . ' / ' . $row->getQuotaFarmers();
                }),
            Column::make('Montant réglé (FCFA)')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->totalAmountQuery($row->id));
                }),
            Column::make('Montant réglé en PUSH / ESPECES (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    //$data['amount_no_push'] = format_amount($row->totalCashQuery($row->id));

                    $data['amount_push'] = format_amount($row->totalPushAmountQuery($row->id));
                    $data['amount_no_push'] = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
                    return view('backend.farmer.amount', compact('data'));
                }),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (Gate::check('PRODUCTEUR EDITION') || Gate::check('PRODUCTEUR DETAIL')) {

                        $nameOne = "";
                        $nameTwo = "";
                        $linkTwo = "";

                        if (Gate::check('PRODUCTEUR EDITION')) {
                            $nameOne = "Modifier";
                        }

                        if (Gate::check('PRODUCTEUR DETAIL')) {
                            $nameTwo = "Détails";
                            $linkTwo = route('backend.farmers.show', ['farmer' => $value]);
                        }

                        return view('backend.farmer.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    // public function query(): Builder
    // {
    // 	if (auth()->user()->type == "DELEGATION") {

    // 		return Farmer::query()
    //         	->with('purchases')
    //        		->whereHas('purchases', function ($query) {
    //             	$query->whereHas('user', function ($query) {
    //                     $query->whereHas('agribusiness', function ($query) {
    //                         $query->where('delegation_id', '=', auth()->user()->delegation_id);
    //                     });
    //                 });
    //         	})

    //         	->when($this->getFilter('search'), function ($query, $search) {
    //             	$query->where('identifier', 'like', '%'.$search.'%');
    //                 $query->orWhere('phone', 'like', '%'.$search.'%');
    //                 $query->orWhere(function ($query) use ($search) {
    //                     $query->where('civility', 'like', '%' . $search . '%')
    //                         ->orWhere('firstname', 'like', '%' . $search . '%')
    //                         ->orWhere('lastname', 'like', '%' . $search . '%');
    //                 })->when($this->getFilter('start_date'), function ($query, $startDate) {
    //                     $query->whereDate('created_at', '>=', $startDate);
    //                 })
    //                 ->when($this->getFilter('end_date'), function ($query, $endDate) {
    //                     $query->whereDate('created_at', '<=', $endDate);
    //                 });

    //         	});
    //     }


    //     if(auth()->user()->isAdmin() || auth()->user()->isDeveloper())
    //     {

    //         $searchTerm = $this->getFilter('search'); // Get the search term
    //         $agribusinessId = auth()->user()->agribusiness_id; // Get the agribusiness ID

    //         return Farmer::when($searchTerm, function ($query, $search) {

    //             $query->where(function ($query) use ($search) {

    //                 $query->where('identifier', 'like', '%'.$search.'%');
    //                 $query->orWhere('phone', 'like', '%'.$search.'%');
    //                 $query->orWhere(function ($query) use ($search) {
    //                     $query->where('civility', 'like', '%' . $search . '%')
    //                         ->orWhere('firstname', 'like', '%' . $search . '%')
    //                         ->orWhere('lastname', 'like', '%' . $search . '%');
    //                 });

    //             });
    //         })->when($this->getFilter('start_date'), function ($query, $startDate) {
    //             $query->whereDate('created_at', '>=', $startDate);
    //         })
    //         ->when($this->getFilter('end_date'), function ($query, $endDate) {
    //             $query->whereDate('created_at', '<=', $endDate);

    //         });


    //     }else{

    //         $agribusinessId = auth()->user()->agribusiness()->first()->id;

    //         $searchTerm = $this->getFilter('search'); // Get the search term
    //         $agribusinessId = auth()->user()->agribusiness_id; // Get the agribusiness ID

    //         return Farmer::whereHas('purchases', function ($query) use ($agribusinessId) {
    //             $query->whereHas('user', function ($query) use ($agribusinessId) {
    //                 $query->where('agribusiness_id', $agribusinessId);
    //             });
    //         })
    //         ->when($searchTerm, function ($query, $search) {
    //             $query->where(function ($query) use ($search) {
    //                 $query->where('identifier', 'like', '%'.$search.'%');
    //                 $query->orWhere('phone', 'like', '%'.$search.'%');
    //                 $query->orWhere(function ($query) use ($search) {
    //                     $query->where('civility', 'like', '%' . $search . '%')
    //                         ->orWhere('firstname', 'like', '%' . $search . '%')
    //                         ->orWhere('lastname', 'like', '%' . $search . '%');
    //                 });
    //             });
    //         })->when($this->getFilter('start_date'), function ($query, $startDate) {
    //             $query->whereDate('created_at', '>=', $startDate);
    //         })
    //         ->when($this->getFilter('end_date'), function ($query, $endDate) {
    //             $query->whereDate('created_at', '<=', $endDate);
    //         });

    //     }


    //     // $uniqueFarmers now contains the list of unique farmers that the agribusiness purchased from


    //     // return Farmer::query()
    //     //     ->retrievingForAgribusinessAndBuyer()
    //     //     //->orderBy('lastname')
    //     //     //->orderBy('firstname')
    //     //     ->orderByDesc('created_at')
    //     //     ->when($this->getFilter('search'), function ($query, $search) {
    //     //         $query->where('identifier', 'like', '%'.$search.'%');
    //     //         $query->orWhere('phone', 'like', '%'.$search.'%');
    //     //         $query->orWhere(function ($query) use ($search) {
    //     //             $query->where('civility', 'like', '%' . $search . '%')
    //     //                 ->orWhere('firstname', 'like', '%' . $search . '%')
    //     //                 ->orWhere('lastname', 'like', '%' . $search . '%');
    //     //         });

    //             // $query->orWhere('civility', 'like', '%'.$search.'%');
    //             // $query->orWhere('phone', 'like', '%'.$search.'%');
    //             // $query->orWhere('birthday', 'like', '%'.$search.'%');
    //             // $query->orWhere('birth_place', 'like', '%'.$search.'%');
    //             // $query->orWhere('residence', 'like', '%'.$search.'%');
    //             // $query->orWhere('delegation', 'like', '%'.$search.'%');
    //             // $query->orWhereHas('agribusiness', function ($query) use ($search) {
    //             //     $query->where('name', 'like', '%'.$search.'%');
    //             //     $query->orWhere('sigle', 'like', '%'.$search.'%');
    //             //     $query->orWhere('address', 'like', '%'.$search.'%');
    //             //     $query->orWhere('address', 'like', '%'.$search.'%');
    //             //     $query->orWhere('created_year', 'like', '%'.$search.'%');
    //             // });
    //             // $query->orWhereHas('buyer', function ($query) use ($search) {
    //             //     $query->where('name', 'like', '%'.$search.'%');
    //             //     $query->orWhere('lastname', 'like', '%'.$search.'%');
    //             //     $query->orWhere('firstname', 'like', '%'.$search.'%');
    //             //     $query->orWhere('phone', 'like', '%'.$search.'%');
    //             //     $query->orWhere('address', 'like', '%'.$search.'%');
    //             //     $query->orWhere('created_year', 'like', '%'.$search.'%');
    //             //     $query->orWhere('type', 'like', '%'.$search.'%');
    //             // });
    //         //});
    // }

    public function query(): Builder
    {
        if (auth()->user()->type == "DELEGATION") {
            return Farmer::query()
                ->with('purchases')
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
            return Farmer::query()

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


            $users_id = User::where('type', 'DELEGUE')->pluck('id')->toArray();

            return Farmer::whereHas('purchases', function ($query) use ($users_id) {
                $query->whereHas('user', function ($query) use ($users_id) {
                    // Chunk the user IDs to avoid SQL Server parameter limit
                    if (count($users_id) > 2000) {
                        $query->where(function ($q) use ($users_id) {
                            foreach (array_chunk($users_id, 2000) as $chunk) {
                                $q->orWhereIn('id', $chunk);
                            }
                        });
                    } else {
                        $query->whereIn('id', $users_id);
                    }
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

        return Farmer::whereHas('purchases', function ($query) use ($agribusinessId) {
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
