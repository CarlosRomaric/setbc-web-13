<?php

namespace App\Http\Livewire\FarmerPreRegister;

use Log;

use App\Models\User;
use App\Models\Farmer;
use Livewire\Component;
use App\Models\FarmerSync;
use Dflydev\DotAccessData\Data;
use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;


class FarmerPreRegisterTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',

    ];

    protected string $tableName = 'farmers';

    public function exportSelected()
    {

        $userId = auth()->user()->id;

        $this->emit('openModal', 'farmer-pre-register.farmer-pre-register-excel', ['userId' => $userId]);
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

                Column::make('Délégué')
                    ->format(function ($value, $column, $row) {
                        if ($row->relationLoaded('lastSyncUser') && $row->lastSyncUser) {
                            return $row->lastSyncUser->firstname . ' ' . $row->lastSyncUser->lastname;
                        }

                        // Solution de fallback
                        $lastSync = FarmerSync::where('farmer_id', $row->id)
                            ->orderBy('synced_at', 'desc')
                            ->first();

                        return $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A';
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

                Column::make('Délégué')
                    ->format(function ($value, $column, $row) {
                        if ($row->relationLoaded('lastSyncUser') && $row->lastSyncUser) {
                            return $row->lastSyncUser->firstname . ' ' . $row->lastSyncUser->lastname;
                        }

                        // Solution de fallback
                        $lastSync = FarmerSync::where('farmer_id', $row->id)
                            ->orderBy('synced_at', 'desc')
                            ->first();

                        return $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A';
                    }),

                Column::make('Cooperative',)
                    ->format(function ($value, $column, $row) {

                        return $row->agribusiness->name;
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


    /*
    public function query(): Builder
    {
        $baseQuery = Farmer::where('kyc', '=', '-2')
            ->with(['agribusiness', 'purchases.user', 'syncUsers'])
            ->select('farmers.*')
            // Jointure pour la recherche sur le nom de l'utilisateur
            ->leftJoin('farmer_syncs', 'farmers.id', '=', 'farmer_syncs.farmer_id')
            ->leftJoin('users', 'farmer_syncs.user_id', '=', 'users.id');

        // Filtres par type d'utilisateur
        if (auth()->user()->type == "DELEGATION") {
            $baseQuery->whereHas('purchases.user.agribusiness', function ($query) {
                $query->where('delegation_id', auth()->user()->delegation_id);
            });
        } elseif (auth()->user()->isAdmin()) {
            $users_id = User::where('type', 'DELEGUE')->pluck('id');
            $baseQuery->whereHas('purchases.user', function ($query) use ($users_id) {
                $query->whereIn('id', $users_id);
            });
        } elseif (!auth()->user()->isDeveloper()) {
            $agribusinessId = auth()->user()->agribusiness_id;
            $baseQuery->whereHas('purchases.user', function ($query) use ($agribusinessId) {
                $query->where('agribusiness_id', $agribusinessId);
            });
        }

        // Gestion de la recherche
        return $baseQuery->when($this->getFilter('search'), function ($query, $search) {
            $query->where(function ($q) use ($search) {
                // Recherche sur les champs du farmer
                $q->where('farmers.identifier', 'like', '%' . $search . '%')
                    ->orWhere('farmers.phone', 'like', '%' . $search . '%')
                    ->orWhere('farmers.other_phone', 'like', '%' . $search . '%')
                    ->orWhere('farmers.civility', 'like', '%' . $search . '%')
                    ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                    // Recherche sur le nom de l'utilisateur qui a synchronisé
                    ->orWhere(function ($q) use ($search) {
                        $q->where('users.firstname', 'like', '%' . $search . '%')
                            ->orWhere('users.lastname', 'like', '%' . $search . '%')
                            ->orWhereRaw("CONCAT(users.firstname, ' ', users.lastname) like ?", ['%' . $search . '%']);
                    })
                    // Recherche sur le nom de l'agribusiness
                    ->orWhereHas('agribusiness', function ($q) use ($search) {
                        $q->where('name', 'like', '%' . $search . '%');
                    });
            });
        })
            ->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('farmers.created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('farmers.created_at', '<=', $endDate);
            })
            // Éviter les doublons dus aux jointures
            ->groupBy('farmers.id');
    }
    */

    public function query(): Builder
    {
        $user = auth()->user();
        $baseQuery = Farmer::where('kyc', '=', '-2')
            ->with([
                'agribusiness',
            ])
            ->select('farmers.*')
            ->orderBy('farmers.created_at', 'desc');

        // Application des filtres selon le type d'utilisateur
        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }

        // Gestion de la recherche
        return $baseQuery->when($this->getFilter('search'), function ($query, $search) use ($user) {
            $query->where(function ($q) use ($search, $user) {
                // Recherche sur les champs du farmer
                $q->where(function ($subQuery) use ($search) {
                    $subQuery->where('farmers.identifier', 'like', '%' . $search . '%')
                        ->orWhere('farmers.phone', 'like', '%' . $search . '%')
                        ->orWhere('farmers.other_phone', 'like', '%' . $search . '%')
                        ->orWhere('farmers.civility', 'like', '%' . $search . '%')
                        ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                        ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                        ->orWhere('farmers.residence', 'like', '%' . $search . '%');
                });

                // Filtre supplémentaire pour les DELEGATION
                if ($user->type == "DELEGATION") {
                    $q->whereHas('agribusiness', function ($q) use ($user, $search) {
                        $q->where('delegation_id', $user->delegation_id)
                            ->where(function ($subQuery) use ($search) {
                                $subQuery->where('name', 'like', '%' . $search . '%')
                                    ->orWhere('departement', 'like', '%' . $search . '%');
                            });
                    });
                }
                // Filtre pour COOPERATIVE et types similaires
                elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
                    $q->where('agribusiness_id', $user->agribusiness_id);
                }

                // Recherche sur les utilisateurs de synchronisation
                $q->orWhereHas('syncUsers', function ($q) use ($search, $user) {
                    $q->where(function ($subQuery) use ($search) {
                        $subQuery->where('users.firstname', 'like', '%' . $search . '%')
                            ->orWhere('users.lastname', 'like', '%' . $search . '%')
                            ->orWhereRaw("CONCAT(users.firstname, ' ', users.lastname) like ?", ['%' . $search . '%']);
                    });

                    if ($user->type == "DELEGATION") {
                        $q->whereHas('delegation', function ($q) use ($user) {
                            $q->where('id', $user->delegation_id);
                        });
                    }
                });
            });
        })
            ->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('farmers.created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('farmers.created_at', '<=', $endDate);
            });
    }




    /*
    public function query(): Builder
    {
        $baseQuery = Farmer::query()
            // Solution universelle pour la comparaison kyc = -2 avec gestion des NULL
            ->where(function ($query) {
                if (config('database.default') === 'sqlsrv') {
                    // Syntaxe SQL Server
                    $query->whereRaw('TRY_CONVERT(INT, kyc) = ?', [-2])
                        ->orWhereNull('kyc');
                } else {
                    // Syntaxe MySQL
                    $query->where('kyc', -2)
                        ->orWhereNull('kyc');
                }
            })
            // Chargement optimisé des relations (compatible les deux SGBD)
            ->with([
                'agribusiness:id,name',
                'purchases.user:id,firstname,lastname,agribusiness_id,delegation_id',
                'syncUsers:id,firstname,lastname'
            ])
            ->select('farmers.*');

        // Filtres par type d'utilisateur (compatible les deux SGBD)
        $userType = auth()->user()->type;
        if ($userType === "DELEGATION") {
            $baseQuery->whereHas('purchases.user.agribusiness', function ($query) {
                $query->where('delegation_id', auth()->user()->delegation_id);
            });
        } elseif (auth()->user()->isAdmin()) {
            $users_id = User::where('type', 'DELEGUE')->pluck('id');
            $baseQuery->whereHas('purchases.user', function ($query) use ($users_id) {
                $query->whereIn('id', $users_id);
            });
        } elseif (!auth()->user()->isDeveloper()) {
            $baseQuery->whereHas('purchases.user', function ($query) {
                $query->where('agribusiness_id', auth()->user()->agribusiness_id);
            });
        }

        // Gestion de la recherche multi-SGBD
        return $baseQuery->when($this->getFilter('search'), function ($query, $search) {
            $query->where(function ($q) use ($search) {
                $q->where('farmers.identifier', 'like', "%{$search}%")
                    ->orWhere('farmers.phone', 'like', "%{$search}%")
                    ->orWhere('farmers.other_phone', 'like', "%{$search}%")
                    ->orWhere('farmers.civility', 'like', "%{$search}%")
                    ->orWhere('farmers.firstname', 'like', "%{$search}%")
                    ->orWhere('farmers.lastname', 'like', "%{$search}%")
                    ->orWhere('farmers.residence', 'like', "%{$search}%")
                    ->orWhereHas('syncUsers', function ($q) use ($search) {
                        if (config('database.default') === 'sqlsrv') {
                            $q->where('firstname', 'like', "%{$search}%")
                                ->orWhere('lastname', 'like', "%{$search}%")
                                ->orWhereRaw("firstname + ' ' + lastname LIKE ?", ["%{$search}%"]);
                        } else {
                            $q->where('firstname', 'like', "%{$search}%")
                                ->orWhere('lastname', 'like', "%{$search}%")
                                ->orWhereRaw("CONCAT(firstname, ' ', lastname) LIKE ?", ["%{$search}%"]);
                        }
                    })
                    ->orWhereHas('agribusiness', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
            });
        })
            ->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('farmers.created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('farmers.created_at', '<=', $endDate);
            })
            // Solution multi-SGBD pour éviter les doublons
            ->when(config('database.default') === 'sqlsrv', function ($query) {
                $query->groupBy('farmers.id');
            }, function ($query) {
                $query->distinct();
            });
    }

    */
}
