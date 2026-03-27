<?php

namespace App\Http\Livewire\Magasinier;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class MagasinierTable extends DataTableComponent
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

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $queryMagasinier = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];

        $this->emit('openModal', 'magasinier.magasinier-excel', ['queryMagasinier' => $queryMagasinier]);
    }

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    public function getDataForExport()
    {
        $data = [];


        foreach ($this->query()->get() as  $row) {
            $numeroTelephone =  $row->phone; // Numéro de téléphone sans formatage

            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);

            // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $nomPrenoms = $row->lastname . ' ' . $row->firstname;

            if ($row->type == "ACHETEUR" || $row->type == "COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE" || $row->type == "PISTEUR") {

                if ($row->type == "ACHETEUR") {
                    $nomPrenoms += ' ' . $numeroTelephoneFormate . ' ' . $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "";
                }

                if ($row->type == "COOPERATIVE" || $row->type == "COOPERATIVE-SUPERVISEUR") {
                    $nomPrenoms += ' ' . $numeroTelephoneFormate;
                }

                if ($row->type == "PISTEUR") {
                    $nomPrenoms += ' ' . $row->buyer->type;
                    $nomPrenoms += ' ' . $row->buyer->name ?? $row->buyer->firstname . ' ' . $row->buyer->lastname;
                }
            }

            if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION" || auth()->user()->type == "DEVELOPER") {

                $data[] = [
                    'Matricule' => $row->reference,
                    'Nom et prénoms' => $nomPrenoms,
                    'Coopérative' => $row->agribusiness->sigle,
                    'Contact' => $row->phone
                ];
            } else {

                $data[] = [
                    'Matricule' => $row->reference,
                    'Nom et prénoms' => $nomPrenoms,
                    'Contact' => $row->phone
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
        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION" || auth()->user()->type == "DEVELOPER" || auth()->user()->type == "AUTRES") {
            return [
                Column::make('Matricule', 'reference')
                    ->format(function ($value, $column, $row) {
                        if (!$row->is_active) {
                            $data = '<b class="text-red-500">' . $value . '</b>';
                        } else {
                            $data = $value;
                        }

                        return view('backend.actions.html', compact('data'));
                    })
                    ->sortable(),
                Column::make('Nom et prenoms', 'lastname')
                    ->format(function ($value, $column, $row) {
                        //dump($row->type);
                        return view('backend.user.fullname', compact('row'));
                    })
                    ->sortable(),

                Column::make('Cooperative', 'agribuisness')
                    ->format(function ($value, $column, $row) {
                        return !is_null($row->agribusiness) ? $row->agribusiness->sigle : '';
                    })
                    ->sortable(),
                Column::make('Delegation Regionale', 'delegation')
                    ->format(function ($value, $column, $row) {
                        return !is_null($row->agribusiness) && !is_null($row->agribusiness->delegation) ? $row->agribusiness->delegation->delegation_name : '';
                    })
                    ->sortable(),

                Column::make('Contacts', 'phone')
                    ->format(function ($value, $column, $row) {
                        //dd($row->phone);
                        return view('backend.user.phone-splitter', compact('row'));
                    }),
            ];
        } else {
            if (auth()->user()->type == 'ADG') {
                return [
                    Column::make('Matricule', 'reference')
                        ->format(function ($value, $column, $row) {
                            if (!$row->is_active) {
                                $data = '<b class="text-red-500">' . $value . '</b>';
                            } else {
                                $data = $value;
                            }

                            return view('backend.actions.html', compact('data'));
                        })
                        ->sortable(),
                    Column::make('Nom et prenoms', 'lastname')
                        ->format(function ($value, $column, $row) {
                            //dump($row->agribusiness);
                            return view('backend.user.fullname', compact('row'));
                        })
                        ->sortable(),

                    Column::make('Contacts', 'phone')
                        ->format(function ($value, $column, $row) {
                            //dd($row->phone);
                            return view('backend.user.phone-splitter', compact('row'));
                        }),
                ];
            } else {
                return [
                    Column::make('Matricule', 'reference')
                        ->format(function ($value, $column, $row) {
                            if (!$row->is_active) {
                                $data = '<b class="text-red-500">' . $value . '</b>';
                            } else {
                                $data = $value;
                            }

                            return view('backend.actions.html', compact('data'));
                        })
                        ->sortable(),
                    Column::make('Nom et prenoms', 'lastname')
                        ->format(function ($value, $column, $row) {
                            //dump($row->agribusiness);
                            return view('backend.user.fullname', compact('row'));
                        })
                        ->sortable(),

                    Column::make('Contacts', 'phone')
                        ->format(function ($value, $column, $row) {

                            return view('backend.user.phone-splitter', compact('row'));
                        }),
                    Column::make('Actions', 'id')
                        ->format(function ($value, $column, $row) {
                            $nameOne = "";
                            $linkOne = "";
                            $nameTwo = "Magasins";
                            $linkTwo = route('backend.magasiniers.storage.create', ['user' => $row->id]);
                            $nameThree = "";
                            $linkThree = "";
                            $nameFour = "";
                            $linkFour = "";
                            if (Gate::check('MAGASINIER EDITION')) {
                                $nameFour = "";
                                $linkFour = "";

                                $nameOne = $row->is_active ? "Modifier" : "";

                                $nameTwo = $row->is_active ? "Désactiver" : "Activer";
                                $linkTwo = route('backend.users.status', ['user' => $value]);
                                return view('backend.magasinier.actions', compact('nameOne', 'nameFour', 'linkFour', 'row', 'nameTwo', 'linkTwo', ));
                            }
                            return null;
                        })
                ];
            }
        }
    }

    public function query(): Builder
    {

        if (auth()->user()->type == "DELEGATION") {

            return User::query()
                ->orderByDesc('created_at')
                ->where('type', '=', 'MAGASINIER')
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) {
                    $query->where('delegation_id', '=', auth()->user()->delegation_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subQuery) use ($search) {
                        $subQuery->where('reference', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . $search . '%')
                            ->orWhere('username', 'like', '%' . $search . '%')
                            ->orWhereHas('agribusiness', function ($q) use ($search) {
                                $q->where('name', 'like', '%' . $search . '%')
                                    ->orWhere('sigle', 'like', '%' . $search . '%');
                            });
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }


        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {

            return User::query()
                ->orderByDesc('created_at')
                ->where('type', '=', 'MAGASINIER')
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($sbquery) use ($search) {
                        $sbquery->where('type', '=', 'MAGASINIER');
                        $sbquery->where('reference', 'like', '%' . $search . '%');
                        $sbquery->orWhere('lastname', 'like', '%' . $search . '%');
                        $sbquery->orWhere('firstname', 'like', '%' . $search . '%');
                        $sbquery->orWhere('email', 'like', '%' . $search . '%');
                        $sbquery->orWhere('phone', 'like', '%' . $search . '%');
                        $sbquery->orWhere('username', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "AUTRES") {
            // return User::query()
            //     ->with('agribusiness')
            //     ->retrievingByType()
            //     ->orderByDesc('created_at')
            //     ->where('type', '=', 'MAGASINIER')
            //     ->when($this->getFilter('search'), function ($query, $search) {
            //         $query->where('reference', 'like', '%'.$search.'%');
            //         $query->orWhere('lastname', 'like', '%'.$search.'%');
            //         $query->orWhere('firstname', 'like', '%'.$search.'%');
            //         $query->orWhere('email', 'like', '%'.$search.'%');
            //         $query->orWhere('phone', 'like', '%'.$search.'%');
            //         $query->orWhere('username', 'like', '%'.$search.'%');
            //     });

            return User::query()
                ->with('agribusiness')
                ->retrievingByType()
                ->orderByDesc('created_at')
                ->where('type', '=', 'MAGASINIER')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('type', '=', 'MAGASINIER')
                            ->where('reference', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . $search . '%')
                            ->orWhere('username', 'like', '%' . $search . '%')
                            ->orWhereHas('agribusiness', function ($agribusinessQuery) use ($search) {
                                $agribusinessQuery->where('sigle', 'like', '%' . $search . '%')
                                    ->orWhere('name', 'like', '%' . $search . '%');
                            });
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    }
}
