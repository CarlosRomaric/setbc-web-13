<?php

namespace App\Http\Livewire\Pisteur;

use App\Models\User;
use App\Models\Year;
use App\Models\Departement;
use App\Models\Speculation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PisteurTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    public $year;

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $queryPisteur = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];
        
        $this->emit('openModal', 'pisteur.pisteur-excel',['queryPisteur'=>$queryPisteur]);
    }

    public function getDataForExcel()
    {
        $data = [];
        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION") {
            foreach ($this->query()->get() as $row) {
                # code...
                $qteAchete = $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);

                $qteLivre =  $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                        return $total + ($purchase_item->verifiedPurchaseItem()->where('status', 'CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                            return $total + $purchase_item->weight;
                        }, 0));
                    }, 0));
                }, 0);

                $data[] = [
                    'Nom & Prénoms' => ($row->buyer->type) . ':' . $row->buyer->name ?? $row->buyer->firstname . ' ' . $row->buyer->lastname,
                    'Contact' => $row->phone,
                    'Quantité achetée (Kg)' => $qteAchete,
                    'Qte livrée (Kg)' => $qteLivre
                ];
            }
        } else {
            foreach ($this->query()->get() as $row) {
                # code...
                $qteAchete = $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);

                $qteLivre =  $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                        return $total + ($purchase_item->verifiedPurchaseItem()->where('status', 'CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                            return $total + $purchase_item->weight;
                        }, 0));
                    }, 0));
                }, 0);

                $object_solde = $row->getSoldeByUser();

                if (isset($object_solde->object) && count($object_solde->object) > 0) {
                    $solde = $object_solde->object[0]->balance;
                } else {
                    $solde = 0;
                }

                $data[] = [
                    'Nom & Prénoms' => ($row->buyer->type) . ':' . $row->buyer->name ?? $row->buyer->firstname . ' ' . $row->buyer->lastname,
                    'Contact' => $row->phone,
                    'solde' => $solde,
                    'Quantité achetée (Kg)' => $qteAchete,
                    'Qte livrée (Kg)' => $qteLivre
                ];
            }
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
        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION") {
            return [
                Column::make('Matricule', 'reference')
                    ->sortable(),
                Column::make('Nom et prénoms', 'lastname')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.fullname', compact('row'));
                    })
                    ->sortable(),
                Column::make('Contact', 'phone')
                    ->sortable(),
                Column::make('Qte achetée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                    }),
                Column::make('Qte livrée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                                return $total + ($purchase_item->verifiedPurchaseItem()->where('status', 'CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                    return $total + $purchase_item->weight;
                                }, 0));
                            }, 0));
                        }, 0);
                    }),
                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        $nameOne = "";
                        $linkOne = "";
                        $nameTwo = "Détails";
                        $linkTwo = route('backend.purchases.user', ['user' => $row]);
                        $nameThree = "";
                        $linkThree = "";




                        if (Gate::check('DELEGUE EDITION')) {
                            $nameOne = "Modifier";
                            return view('backend.delegue.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'row'));
                        }
                        return null;
                    })
            ];
        } else {

            return [
                Column::make('Matricule', 'reference')
                    ->sortable(),
                Column::make('Nom et prénoms', 'lastname')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.fullname', compact('row'));
                    })
                    ->sortable(),
                Column::make('Contact', 'phone')
                    ->sortable(),
                Column::make('Solde')
                    ->format(function ($value, $column, $row) {
                        $object_solde = $row->getSoldeByUser();

                        if (isset($object_solde->object) && count($object_solde->object) > 0)
                            return $object_solde->object[0]->balance;
                        else
                            return 0;
                    }),
                Column::make('Qte achetée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                    }),
                Column::make('Qte livrée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                                return $total + ($purchase_item->verifiedPurchaseItem()->where('status', 'CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                    return $total + $purchase_item->weight;
                                }, 0));
                            }, 0));
                        }, 0);
                    }),
                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        $nameOne = "";
                        $linkOne = "";
                        $nameTwo = "Détails";
                        $linkTwo = route('backend.purchases.user', ['user' => $row]);
                        $nameThree = "";
                        $nameFor = "Recharger";
                        $linkFor = 'delegue.recharger-delegue';
                        $nameFive = "Debiter";
                        $linkFive = 'delegue.debiter-delegue';
                        $linkThree = "";
                        if (Gate::check('DELEGUE EDITION')) {
                            $nameOne = "Modifier";
                            return view('backend.delegue.actions', compact('nameOne', 'nameTwo', 'nameFor', 'nameFive',  'linkTwo',  'linkFor', 'linkFive', 'row'));
                        }
                        return null;
                    })
            ];
        }
    }

    public function query(): Builder
    {

        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id'))) ? Year::where([['state', 1], ['speculation_id', Speculation::where('speculation_name', 'Cacao')->first()->id]])->first() : Year::find(session()->get('year_id'));

        // Requête de base qui inclut les utilisateurs PISTEUR et DELEGUE liés à des agribusinesses avec référence commençant par 'A'
        $baseQuery = User::query()
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->where(function($query) {
                $query->where('users.type', '=', 'PISTEUR')
                      ->orWhere(function($q) {
                          $q->where('users.type', '=', 'DELEGUE')
                            ->where('agribusinesses.reference', 'like', 'A%');
                      });
            })
            ->select('users.*');

        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "AUTRES") {
            return $baseQuery
                ->with('agribusiness')
                ->orderByDesc('users.created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where(function($q) {
                            $q->where('users.type', '=', 'PISTEUR')
                              ->orWhere(function($subQ) {
                                  $subQ->where('users.type', '=', 'DELEGUE')
                                       ->where('agribusinesses.reference', 'like', 'A%');
                              });
                        })
                        ->where(function ($q) use ($search) {
                            $q->where('users.reference', 'like', '%' . $search . '%')
                                ->orWhere('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhere('users.email', 'like', '%' . $search . '%')
                                ->orWhereHas('agribusiness', function ($query) use ($search) {
                                    $query->where('sigle', 'like', '%' . $search . '%');
                                })
                                ->orWhere('users.phone', 'like', '%' . $search . '%')
                                ->orWhere('users.username', 'like', '%' . $search . '%');
                        });
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('users.created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('users.created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR") {
            return $baseQuery
                ->with('agribusiness')
                ->where('users.agribusiness_id', '=', auth()->user()->agribusiness_id)
                ->orderByDesc('users.created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where(function($q) {
                            $q->where('users.type', '=', 'PISTEUR')
                              ->orWhere(function($subQ) {
                                  $subQ->where('users.type', '=', 'DELEGUE')
                                       ->where('agribusinesses.reference', 'like', 'A%');
                              });
                        })
                        ->where(function ($q) use ($search) {
                            $q->where('users.reference', 'like', '%' . $search . '%')
                                ->orWhere('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhere('users.email', 'like', '%' . $search . '%')
                                ->orWhereHas('agribusiness', function ($query) use ($search) {
                                    $query->where('sigle', 'like', '%' . $search . '%');
                                })
                                ->orWhere('users.phone', 'like', '%' . $search . '%')
                                ->orWhere('users.username', 'like', '%' . $search . '%');
                        });
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('users.created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('users.created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "DELEGATION") {
            $delegation = auth()->user()->delegation->identifier;
            $departements = Departement::where('delegation_id', $delegation)->pluck('name');

            return $baseQuery
                ->with('agribusiness')
                ->whereIn('users.departement', $departements)
                ->orderByDesc('users.created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where(function($q) {
                            $q->where('users.type', '=', 'PISTEUR')
                              ->orWhere(function($subQ) {
                                  $subQ->where('users.type', '=', 'DELEGUE')
                                       ->where('agribusinesses.reference', 'like', 'A%');
                              });
                        })
                        ->where(function ($q) use ($search) {
                            $q->where('users.reference', 'like', '%' . $search . '%')
                                ->orWhere('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhere('users.email', 'like', '%' . $search . '%')
                                ->orWhereHas('agribusiness', function ($query) use ($search) {
                                    $query->where('sigle', 'like', '%' . $search . '%');
                                })
                                ->orWhere('users.phone', 'like', '%' . $search . '%')
                                ->orWhere('users.username', 'like', '%' . $search . '%');
                        });
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('users.created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('users.created_at', '<=', $endDate);
                });
        }
    }
}
