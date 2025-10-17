<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\User;
use App\Models\Stock;
use App\Models\Permission;
use App\Models\Agribusiness;
use App\Models\Delegation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class AgribusinessTable extends DataTableComponent
{
    use LivewireAlert;

    public $delegation_id;
    public $delegationCoop;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
        'sigle' => 'Sigle',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $pageName = 'agribusinesses';

    public function exportSelected()
    {
        $queryAgribusiness = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'agribusiness.agribusiness-excel', ['queryAgribusiness' => $queryAgribusiness]);
    }


    public function filters(): array
    {
        $filters = [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];

        // Add delegation filter for admin users
        $user = auth()->user();
        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            $delegations = Delegation::all()->pluck('delegation_name', 'id')->toArray();
            $filters['delegation_filter'] = Filter::make('Délégation')
                ->select($delegations, 'Toutes les délégations');
        }

        return $filters;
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
            DB::table($this->pageName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Identifiant', 'reference')
                ->format(function ($value, $column, $row) {

                    // return Agribusiness::agribusinessBuyQuery($value);
                    $data = "<b>$value</b>";
                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Sigle')
                ->format(function ($value, $column, $row) {
                    $data = '<div class="flex flex-row text-cent">
                        <div class="flex flex-col px">
                            <div class="text-md font-bolder"><b>' . $row->sigle . '</b></div>
                        </div>
                    </div>';
                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Délégation régionale')
                ->format(function ($value, $column, $row) {
                    $data = '<div class="flex flex-row text-cent">
                        <div class="flex flex-col px">
                            <div class="text-md font-bolder"><b>' . $row->delegation->delegation_name . '</b></div>
                        </div>
                    </div>';
                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Nom de coopérative', 'name')
                ->format(function ($value, $column, $row) {
                    return view('backend.agribusiness.name', compact('row'));
                    //return $row->name;
                }),
            Column::make('Contact', 'phone')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.phone-splitter', compact('row'));
                }),
            // Column::make('Qté en stock (Kg)', 'id')
            //     ->format(function ($value, $column, $row) {
            //         $data = "<b>" . format_amount(Stock::agribusinessVerifiedStockQuery($value)) . "</b>";
            //         return view('backend.actions.html', compact('data'));
            //     }),
            Column::make('Qté achetée (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                    $data = "<b>" . format_amount(Agribusiness::agribusinessBuyQuery($value)) . "</b>";
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Action(s)', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";

                    if (auth()->user()->type == 'CONSEIL' || auth()->user()->type == 'DELEGATION') {

                        $nameTwo = "Consulter le tableau de bord";
                        $linkTwo =  "/cooperatives/$value/show";
                        // $nameThree = $row->status==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                        // $linkThree = route('backend.agribusinesses.status', ['agribusiness' => $value]);
                        // $linkThree =  '#';

                    }
                    if (Gate::check('COOPERATIVE EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.agribusiness.actions', compact(['nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree'], 'row'));
                    } else {
                        return view('backend.agribusiness.actions', compact(['nameTwo', 'linkTwo', 'nameThree', 'linkThree'], 'row'));
                    }
                })
        ];
    }
    /*
    public function query(): Builder
    {
        $this->delegation_id = session()->get('delegation_id');

        $isAdminOrSpecialRole = auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent();
        $isDelegationIdEmpty = is_null($this->delegation_id) || $this->delegation_id == "";

        $query = Agribusiness::query()
            ->orderByDesc('created_at')
            ->where('reference', 'like', 'SC%')
            ->with(['delegation', 'users']);

        if ($isAdminOrSpecialRole && $isDelegationIdEmpty) {
            $query->when($this->getFilter('search'), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('reference', 'like', 'SC' . $search . '%')
                        ->orWhere('phone', 'like', str_replace(' ', '', $search) . '%')
                        ->orWhere('name', 'like', $search . '%')
                        ->orWhere('sigle', 'like', $search . '%')
                        ->orWhere('city', 'like', $search . '%')
                        ->orWhere('departement', 'like', $search . '%')
                        ->orWhere('address', 'like', $search . '%')
                        ->orWhere('sms_amount', 'like', $search . '%')
                        ->orWhereHas('delegation', function ($q) use ($search) {
                            $q->where('delegation_name', 'like', $search . '%');
                        });
                });
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        } else {
            if (is_null($this->delegation_id)) {
                $this->delegation_id = auth()->user()->delegation->id;
            }

            $query->where('delegation_id', '=', $this->delegation_id)
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('reference', 'like', 'SC' . $search . '%')
                            ->orWhere('phone', 'like', str_replace(' ', '', $search) . '%')
                            ->orWhere('name', 'like', $search . '%')
                            ->orWhere('sigle', 'like', $search . '%')
                            ->orWhere('city', 'like', $search . '%')
                            ->orWhere('departement', 'like', $search . '%')
                            ->orWhere('address', 'like', $search . '%')
                            ->orWhere('sms_amount', 'like', $search . '%')
                            ->orWhereHas('delegation', function ($q) use ($search) {
                                $q->where('delegation_name', 'like', $search . '%');
                            });
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        return $query;
    }
    */

    public function query(): Builder
    {
        $this->delegation_id = session()->get('delegation_id');

        $query = Agribusiness::query()
            ->orderByDesc('created_at')
            ->where('reference', 'like', 'SC%')
            ->with(['delegation', 'users']);

        if ($this->shouldShowAllDelegations()) {
            // Apply delegation filter if selected by admin
            $this->applyDelegationFilter($query);
            $this->applySearchFilters($query);
            $this->applyDateFilters($query);
        } else {
            $this->ensureDelegationIdIsSet();
            $query->where('delegation_id', $this->delegation_id);
            $this->applySearchFilters($query);
            $this->applyDateFilters($query);
        }

        return $query;
    }

    protected function shouldShowAllDelegations(): bool
    {
        $user = auth()->user();
        return ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent())
            && empty($this->delegation_id);
    }

    protected function ensureDelegationIdIsSet(): void
    {
        if (empty($this->delegation_id)) {
            $this->delegation_id = auth()->user()->delegation->id;
        }
    }

    protected function applySearchFilters(Builder $query): void
    {
        $query->when($this->getFilter('search'), function (Builder $query, $search) {
            $query->where(function (Builder $query) use ($search) {
                // 1. Recherche exacte si l'utilisateur tape "SC..."
                if (str_starts_with($search, 'SC')) {
                    $query->where('reference', 'like', $search . '%');
                }
                // 2. Recherche standard avec préfixe SC
                else {
                    $query->where('reference', 'like', 'SC' . $search . '%');
                }

                // Recherche sur les autres champs
                $query->orWhere('phone', 'like', str_replace(' ', '', $search) . '%')
                    ->orWhere('name', 'like', '%' . $search . '%')
                    ->orWhere('sigle', 'like', '%' . $search . '%')
                    ->orWhere('city', 'like', '%' . $search . '%')
                    ->orWhere('departement', 'like', '%' . $search . '%')
                    ->orWhere('address', 'like', '%' . $search . '%')
                    ->orWhere('sms_amount', 'like', '%' . $search . '%')
                    ->orWhereHas('delegation', function (Builder $q) use ($search) {
                        $q->where('delegation_name', 'like', '%' . $search . '%');
                    });
            });
        });
    }
    protected function applyDateFilters(Builder $query): void
    {
        $query->when($this->getFilter('start_date'), function (Builder $query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })->when($this->getFilter('end_date'), function (Builder $query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        });
    }

    protected function applyDelegationFilter(Builder $query): void
    {
        $query->when($this->getFilter('delegation_filter'), function (Builder $query, $delegationId) {
            $query->where('delegation_id', $delegationId);
        });
    }
}
