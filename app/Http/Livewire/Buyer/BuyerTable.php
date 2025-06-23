<?php

namespace App\Http\Livewire\Buyer;

use App\Models\Buyer;
use App\Models\Stock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Agribusiness;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class BuyerTable extends DataTableComponent
{
    use LivewireAlert;

    public $delegation_id;
    public $delegationCoop;

    protected $listeners = ['refreshList' => 'query'];



    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        //'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];


    protected string $tableName = 'buyers';

    public function exportSelected()
    {
        $queryBuyer = $this->query()->get();
        $this->emit('openModal', 'buyer.buyer-excel', ['queryBuyer' => $queryBuyer]);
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
            $numeroTelephone =  $row->phone;
            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);

            // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $data[] = [
                'Type/RC' => $row->type . '/' . $row->commercial_register,
                'raison sociale' => $row->type == 'PARTICULIER' ? $row->lastname . ' ' . $row->firstname : $row->name,
                'Numéro de Téléphone' => $numeroTelephoneFormate,
                'Qté achetée  (kg)' => 0,
                'Qté en stock (kg)' => Stock::buyerVerifiedStock($row->id)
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
            Column::make('Nom Acheteur', 'name')
                ->format(function ($value, $column, $row) {
                    return view('backend.agribusiness.name', compact('row'));
                    //return $row->name;
                }),
            Column::make('Contact', 'phone')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.phone-splitter', compact('row'));
                }),
            Column::make('Qté en stock (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                    $data = "<b>" . format_amount(Stock::agribusinessVerifiedStockQuery($value)) . "</b>";
                    return view('backend.actions.html', compact('data'));
                }),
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

    public function query(): Builder
    {
        // return Agribusiness::query()
        //     ->orderByDesc('firstname')
        //     ->when($this->getFilter('search'), function ($query, $search) {
        //         $query->where('name', 'like', '%'.$search.'%');
        //         $query->orWhere('lastname', 'like', '%'.$search.'%');
        //         $query->orWhere('firstname', 'like', '%'.$search.'%');
        //         $query->orWhere('phone', 'like', '%'.$search.'%');
        //         $query->orWhere('address', 'like', '%'.$search.'%');
        //         $query->orWhere('type', 'like', '%'.$search.'%');
        //         $query->orWhere('created_year', 'like', '%'.$search.'%');
        //     })->when($this->getFilter('start_date'), function ($query, $startDate) {
        //         $query->whereDate('created_at', '>=', $startDate);
        //     })
        //     ->when($this->getFilter('end_date'), function ($query, $endDate) {
        //         $query->whereDate('created_at', '<=', $endDate);
        //     });

        $this->delegation_id = session()->get('delegation_id');

        $isAdminOrSpecialRole = auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent();
        $isDelegationIdEmpty = is_null($this->delegation_id) || $this->delegation_id == "";

        // Requête de base avec filtre "reference LIKE 'PA%'"
        $query = Agribusiness::query()
            ->where('reference', 'like', 'A%') // <-- Filtre ajouté ici
            ->orderByDesc('created_at')
            ->with(['delegation', 'users']);

        if ($isAdminOrSpecialRole && $isDelegationIdEmpty) {
            $query->when($this->getFilter('search'), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('reference', 'like', $search . '%')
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
                        $query->where('reference', 'like', $search . '%')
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
}
