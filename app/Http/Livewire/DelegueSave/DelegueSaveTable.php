<?php

namespace App\Http\Livewire\DelegueSave;

use App\Models\User;
use App\Models\DelegueSave;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class DelegueSaveTable extends DataTableComponent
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

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $queryDelegueSave = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];
        
        $this->emit('openModal', 'delegue-save.delegue-save-excel', ['queryDelegueSave' => $queryDelegueSave]);
    }

    public function getForDataExcel()
    {
        $data = [];

        foreach ($this->query()->get() as $row) {
            if ($row->status == 0):
                $status = 'En attente de validation CCC';
            elseif ($row->status == 1):
                $status = User::where('username_panelys', '=', $row->username)->count() == 1 ? "Délégué créé" : "Validation PUSH en attente";
            elseif ($row->status == 3):
                $satus = 'Création de compte refusé';
            endif;
            $data[] = [
                'Matricule' => '' . $row->reference . '',
                'Nom et Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contact' => $row->phone,
                'statut' => $status,
                'Date de creation' => date('Y-m-d', strtotime($row->created_at)),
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
        if (auth()->user()->type == 'COOPERATIVE' || auth()->user()->type == 'COOPERATIVE-SUPERVISEUR') {
            return [
                Column::make('Matricule', 'reference')
                    ->sortable(),
                Column::make('Nom et prénoms')
                    ->format(function ($value, $column, $row) {
                        //dump(auth()->user()->agribusiness_id);
                        return view('backend.user.fullname', compact('row'));
                    }),
                // Column::make('Email', 'email'),
                Column::make('Contacts', 'phone')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.phone-splitter', compact('row'));
                    }),
                Column::make('Statut')
                    ->format(function ($value, $column, $row) {

                        if ($row->status == 0):
                            $data = '<div class="text-red-500">En attente de validation CCC</div>';
                        elseif ($row->status == 1):
                            $data =  User::where('username_panelys', '=', $row->username)->count() == 1 ? '<div class="text-green-500">Délégué validé</div>' : '<div class="text-blue-500">En attente de validation PUSH</div>';
                        elseif ($row->status == 3):
                            $data = '<div class="text-red-500 blink">Création de compte refusé</div">';
                        endif;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Date de création')
                    ->format(function ($value, $column, $row) {
                        return date('d-m-Y', strtotime($row->created_at));
                    })
                // Column::make('Actions', 'id')
                //     ->format(function($value, $column, $row) {
                //         $nameThree = "";
                //         $linkThree = "";
                //         if (Gate::check('DELEGUE DEMANDE VALIDATION') && $row->status==0) {
                //             $nameThree = "Traiter la demande";
                //             $linkThree = route('backend.delegue-saves.status', ['delegue_save' => $value]);
                //             return view('backend.delegue-save.actions', compact('linkThree','nameThree','row'));
                //         }
                //         return null;
                //     })
            ];
        } else {
            return [
                Column::make('Matricule', 'reference')
                    ->sortable(),
                Column::make('Nom et prenoms')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.fullname', compact('row'));
                    }),
                // Column::make('Email', 'email'),
                Column::make('Contacts', 'phone')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.phone-splitter', compact('row'));
                    }),
                Column::make('Statut')
                    ->format(function ($value, $column, $row) {

                        if ($row->status == 0):
                            $data = '<div class="text-red-500">En attente de validation CCC</div>';
                        elseif ($row->status == 1):
                            $data =  User::where('username_panelys', '=', $row->username)->count() == 1 ? '<div class="text-green-500">Délégué validé</div>' : '<div class="text-blue-500">En attente de validation</div>';
                        elseif ($row->status == 3):
                            $data = '<div class="text-red-500 blink">Création de compte refusé</div">';
                        endif;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Date de création')
                    ->format(function ($value, $column, $row) {
                        return date('Y-m-d', strtotime($row->created_at));
                    }),

                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        // dump($value);
                        $nameThree = "";
                        $linkThree = "";
                        if (Gate::check('DELEGUE DEMANDE VALIDATION') && $row->status == 0) {
                            $nameThree = "Traiter la demande";
                            $linkThree = route('backend.delegue-saves.status', ['delegue_save' => $value]);
                            return view('backend.delegue-save.actions', compact('linkThree', 'nameThree', 'row'));
                        }
                        return null;
                    }),


            ];
        }
    }

    public function query(): Builder
    {

        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR") {

            // return DelegueSave::query()
            //     ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
            //     ->where('status','<>',2)
            //     ->orderByDesc('created_at')
            //     ->when($this->getFilter('search'), function ($query, $search) {
            //         $query->where('reference', 'like', '%'.$search.'%');
            //         $query->orWhere('lastname', 'like', '%'.$search.'%');
            //         $query->orWhere('firstname', 'like', '%'.$search.'%');
            //         $query->orWhere('email', 'like', '%'.$search.'%');
            //         $query->orWhere('phone', 'like', '%'.$search.'%');
            //     });
            return DelegueSave::query()
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                ->where('status', '<>', 2)
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                            ->where('reference', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . $search . '%')
                            ->orWhere('created_at', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        } else {
            return DelegueSave::query()
                ->where('status', '<>', 2)
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                            ->where('reference', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . $search . '%')
                            ->orWhere('created_at', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    }
}
