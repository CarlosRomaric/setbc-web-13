<?php

namespace App\Http\Livewire\Adg;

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

class AdgTable extends DataTableComponent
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
        $userId = auth()->user()->id;
        $queryAdg = $this->query()->get();
        //dd($queryAdg);
        $this->emit('openModal', 'adg.adg-excel', ['userId' => $userId]);
        $data = $this->getDataForExcel();

        //return Excel::download(new ExportExcel($data), 'document-liste-gestionnaire-de-chargement-'.date('d-m-Y-H-m').'.xlsx');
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

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {

            if (isset($row->sender)) {
                $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage

                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);

                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);

                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
            } else {
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
            }
            $data[] = [
                "Matricule" => $row->reference,
                'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contact' => $numeroTelephoneFormate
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
            Column::make('Matricule', 'refernece')
                ->format(function ($value, $column, $row) {
                    return $row->reference;
                }),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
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
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    $nameFour = "";
                    $linkFour = "";

                    if (Gate::check('ADG EDITION')) {
                        $nameOne = "Modifier";
                        $nameTwo = $row->is_active ? "Désactiver" : "Activer";
                        $linkTwo = route('backend.users.status', ['user' => $value]);
                        $nameFour = "Reclamation";
                        $linkFour = 'adg.adg-reclamation';
                        return view('backend.adg.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'row'));
                    }


                    return null;
                })
        ];
    }

    /*
    public function query(): Builder
    {
        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {
            return User::query()
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                ->retrievingByType()
                //->orderBy('lastname')
                //->orderBy('firstname')
                ->where('type', '=', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {

                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', '%' . $search . '%');
                        $subquery->orWhere('lastname', 'like', '%' . $search . '%');
                        $subquery->orWhere('firstname', 'like', '%' . $search . '%');
                        $subquery->orWhere('email', 'like', '%' . $search . '%');
                        $subquery->orWhere('phone', 'like', '%' . $search . '%');
                        $subquery->orWhere('username', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "DELEGATION") {
            return User::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) {
                    $query->where('delegation_id', '=', auth()->user()->delegation_id);
                })
                ->where('type', '=', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%' . $search . '%');
                    $query->orWhere('lastname', 'like', '%' . $search . '%');
                    $query->orWhere('firstname', 'like', '%' . $search . '%');
                    $query->orWhere('email', 'like', '%' . $search . '%');
                    $query->orWhere('phone', 'like', '%' . $search . '%');
                    $query->orWhere('username', 'like', '%' . $search . '%');
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "AUTRES") {
            return User::query()
                ->where('type', '=', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%' . $search . '%');
                    $query->orWhere('lastname', 'like', '%' . $search . '%');
                    $query->orWhere('firstname', 'like', '%' . $search . '%');
                    $query->orWhere('email', 'like', '%' . $search . '%');
                    $query->orWhere('phone', 'like', '%' . $search . '%');
                    $query->orWhere('username', 'like', '%' . $search . '%');
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    }
    */


    public function query(): Builder
    {
        $user = auth()->user();

        if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            return User::query()
                ->where('agribusiness_id', $user->agribusiness_id)
                ->retrievingByType()
                ->where('type', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', "%$search%")
                            ->orWhere('lastname', 'like', "%$search%")
                            ->orWhere('firstname', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%")
                            ->orWhere('phone', 'like', "%$search%")
                            ->orWhere('username', 'like', "%$search%");
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if ($user->type === 'DELEGATION') {
            return User::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('delegation_id', $user->delegation_id);
                })
                ->where('type', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', "%$search%")
                            ->orWhere('lastname', 'like', "%$search%")
                            ->orWhere('firstname', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%")
                            ->orWhere('phone', 'like', "%$search%")
                            ->orWhere('username', 'like', "%$search%");
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (in_array($user->type, ['CONSEIL', 'AUTRES'])) {
            return User::query()
                ->where('type', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', "%$search%")
                            ->orWhere('lastname', 'like', "%$search%")
                            ->orWhere('firstname', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%")
                            ->orWhere('phone', 'like', "%$search%")
                            ->orWhere('username', 'like', "%$search%");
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
}
