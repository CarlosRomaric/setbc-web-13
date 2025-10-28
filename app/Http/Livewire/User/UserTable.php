<?php

namespace App\Http\Livewire\User;

use App\Models\User;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class UserTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    public function filters(): array
    {
        // Récupérer les délégations régionales pour le filtre
        $regionalDelegations = \App\Models\Delegation::pluck('delegation_name', 'delegation_name')->toArray();
        
        // Récupérer les rôles pour le filtre
        $roles = \App\Models\Role::pluck('name', 'name')->toArray();

        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([]),
            'regional_delegation' => Filter::make('Délégation Régionale')
                ->select($regionalDelegations),
            'role' => Filter::make('Rôle')
                ->select($roles)
        ];
    }

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $queryUser = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'user.user-excel', ['queryUser' => $queryUser]);
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {

            $numeroTelephone = $row->phone; // Numéro de téléphone sans formatage

            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);

            // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $name = "";
            if ($row->type == "ACHETEUR" || $row->type == "COOPERATIVE" || $row->type == "COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE" || $row->type == "PISTEUR") {
                if ($row->type == "ACHETEUR") {
                    $name = $numeroTelephoneFormate . ' ' . $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "";
                }
                if ($row->type == "COOPERATIVE" || $row->type == "COOPERATIVE-SUPERVISEUR") {
                    $name = $numeroTelephoneFormate;
                }
                if ($row->type == "PISTEUR") {
                    $name = $row->buyer->type . ': ' . $row->buyer->name ?? $row->buyer->firstname . ' ' . $row->buyer->lastname;
                }
            }
            $role = [];
            foreach ($row->roles as $value) {
                $role = $value->name . ' ';
            }

            $data[] = [
                'Nom & Prénoms' => $name,
                'Email' => $row->email,
                'Role' => $role,
                'Crée le ' => date('d-m-Y', strtotime($row->created_at)),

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
        $columns = [
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Email', 'email'),
            Column::make('Rôles', 'roles')
                ->format(function ($value, $column, $row) {

                    return view('backend.user.role-items', compact('value'));
                })
        ];

        // Ajouter les colonnes Délégation régionale et Coopérative uniquement pour certains types d'utilisateurs
        if (in_array(auth()->user()->type, ['CONSEIL', 'AUTRES', 'DELEGATION'])) {
            $columns[] = Column::make('Délégation régionale', 'regional_delegation_name')
                ->format(function ($value, $column, $row) {
                    return $row->regional_delegation_name ?? 'N/A';
                })
                ->sortable();
                
            $columns[] = Column::make('Coopérative', 'agribusiness.name')
                ->format(function ($value, $column, $row) {
                    return $row->agribusiness ? $row->agribusiness->name : 'N/A';
                })
                ->sortable();
        }

        $columns[] = Column::make('Crée le', 'created_at')
            ->format(function ($value, $column, $row) {
                return date('d-m-Y H:i:s', strtotime($value));
            })
            ->sortable();
            
        $columns[] = Column::make('Actions', 'id')
            ->format(function ($value, $column, $row) {
                if (Gate::check('USER EDITION') || Gate::check('USER ASSIGN ROLE')) {

                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    $nameFour = "";
                    $linkFour = "";

                    if (Gate::check('USER EDITION')) {
                        $nameOne = "Modifier";
                    }

                    if (Gate::check('USER ASSIGN ROLE')) {
                        $nameTwo = "Rôles";
                        $nameTwo = '';
                        $linkTwo = route('backend.users.role.create', ['user' => $value]);
                    }
                    // $nameFour = "Reclamation";
                    // $linkFour =  "user.user-reclamation";

                    return view('backend.user.actions', compact('nameOne', 'nameTwo', 'linkTwo',  'row'));
                }
                return null;
            });

        return $columns;
    }

    public function query(): Builder
    {
        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {
            return User::query()
                ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->leftJoin('delegations as regional_delegations', 'agribusinesses.delegation_id', '=', 'regional_delegations.id')
                ->select('users.*', 'regional_delegations.delegation_name as regional_delegation_name', 'agribusinesses.name as agribusiness_name')
                ->with('agribusiness')
                ->orderByDesc('created_at')
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                //->where('username_panelys', '=', auth()->user()->username_panelys)
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->retrievingByType();
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('users.lastname', 'like', '%' . $search . '%');
                        $subquery->orWhere('users.firstname', 'like', '%' . $search . '%');
                        $subquery->orWhere('users.email', 'like', '%' . $search . '%');
                        $subquery->orWhere('users.phone', 'like', '%' . $search . '%');
                        $subquery->orWhere('users.username', 'like', '%' . $search . '%');
                        $subquery->orWhereHas('roles', function ($q) use ($search) {
                            $q->where('name', 'like', '%' . $search . '%');
                        });
                        $subquery->orWhere('regional_delegations.delegation_name', 'like', '%' . $search . '%');
                        $subquery->orWhere('agribusinesses.name', 'like', '%' . $search . '%');
                    });
                })
                ->when($this->getFilter('regional_delegation'), function ($query, $regionalDelegation) {
                    $query->where('regional_delegations.delegation_name', $regionalDelegation);
                })
                ->when($this->getFilter('role'), function ($query, $role) {
                    $query->whereHas('roles', function ($q) use ($role) {
                        $q->where('name', $role);
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('users.created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('users.created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "AUTRES") {

            return User::query()
                ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->leftJoin('delegations as regional_delegations', 'agribusinesses.delegation_id', '=', 'regional_delegations.id')
                ->select('users.*', 'regional_delegations.delegation_name as regional_delegation_name', 'agribusinesses.name as agribusiness_name')
                ->with('agribusiness')
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->retrievingByType();
                    $query->where('users.lastname', 'like', '%' . $search . '%');
                    $query->orWhere('users.firstname', 'like', '%' . $search . '%');
                    $query->orWhere('users.email', 'like', '%' . $search . '%');
                    $query->orWhere('users.phone', 'like', '%' . $search . '%');
                    $query->orWhere('users.username', 'like', '%' . $search . '%');
                    $query->orWhereHas('roles', function ($q) use ($search) {
                        $q->where('name', 'like', '%' . $search . '%');
                    });
                    $query->orWhere('regional_delegations.delegation_name', 'like', '%' . $search . '%');
                    $query->orWhere('agribusinesses.name', 'like', '%' . $search . '%');
                })
                ->when($this->getFilter('regional_delegation'), function ($query, $regionalDelegation) {
                    $query->where('regional_delegations.delegation_name', $regionalDelegation);
                })
                ->when($this->getFilter('role'), function ($query, $role) {
                    $query->whereHas('roles', function ($q) use ($role) {
                        $q->where('name', $role);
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
            return User::query()
                ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->leftJoin('delegations as regional_delegations', 'agribusinesses.delegation_id', '=', 'regional_delegations.id')
                ->select('users.*', 'regional_delegations.delegation_name as regional_delegation_name', 'agribusinesses.name as agribusiness_name')
                ->with('agribusiness')
                ->where('users.delegation_id', '=', auth()->user()->delegation_id)
                ->orderByDesc('created_at')
                // ->where('username_panelys','=',auth()->user()->username_panelys)
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->retrievingByType();
                    $query->where('users.lastname', 'like', '%' . $search . '%');
                    $query->orWhere('users.firstname', 'like', '%' . $search . '%');
                    $query->orWhere('users.email', 'like', '%' . $search . '%');
                    $query->orWhere('users.phone', 'like', '%' . $search . '%');
                    $query->orWhere('users.username', 'like', '%' . $search . '%');
                    $query->orWhereHas('roles', function ($q) use ($search) {
                        $q->where('name', 'like', '%' . $search . '%');
                    });
                    $query->orWhere('regional_delegations.delegation_name', 'like', '%' . $search . '%');
                    $query->orWhere('agribusinesses.name', 'like', '%' . $search . '%');
                })
                ->when($this->getFilter('regional_delegation'), function ($query, $regionalDelegation) {
                    $query->where('regional_delegations.delegation_name', $regionalDelegation);
                })
                ->when($this->getFilter('role'), function ($query, $role) {
                    $query->whereHas('roles', function ($q) use ($role) {
                        $q->where('name', $role);
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('users.created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('users.created_at', '<=', $endDate);
                });
        }

        return User::query()
            ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('delegations as regional_delegations', 'agribusinesses.delegation_id', '=', 'regional_delegations.id')
            ->select('users.*', 'regional_delegations.delegation_name as regional_delegation_name', 'agribusinesses.name as agribusiness_name')
            ->with('agribusiness')
            ->retrievingByType()
            ->orderByDesc('created_at')
            //->orderBy('lastname')
            //->orderBy('firstname')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->retrievingByType();
                $query->where('users.lastname', 'like', '%' . $search . '%');
                $query->orWhere('users.firstname', 'like', '%' . $search . '%');
                $query->orWhere('users.email', 'like', '%' . $search . '%');
                $query->orWhere('users.phone', 'like', '%' . $search . '%');
                $query->orWhere('users.username', 'like', '%' . $search . '%');
                $query->orWhereHas('roles', function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%');
                });
                $query->orWhere('regional_delegations.delegation_name', 'like', '%' . $search . '%');
                $query->orWhere('agribusinesses.name', 'like', '%' . $search . '%');
            })
            ->when($this->getFilter('regional_delegation'), function ($query, $regionalDelegation) {
                $query->where('regional_delegations.delegation_name', $regionalDelegation);
            })
            ->when($this->getFilter('role'), function ($query, $role) {
                $query->whereHas('roles', function ($q) use ($role) {
                    $q->where('name', $role);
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
