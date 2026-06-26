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

    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
    ];



    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];


    protected string $tableName = 'buyers';

    public function exportSelected()
    {
        $queryBuyer = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];
        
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
                    $delegationName = $row->delegation ? $row->delegation->delegation_name : 'N/A';
                    $data = '<div class="flex flex-row text-cent">
                        <div class="flex flex-col px">
                            <div class="text-md font-bolder"><b>' . $delegationName . '</b></div>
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
        $this->delegation_id = session()->get('delegation_id');

        $query = Agribusiness::query()
            ->orderByDesc('created_at')
            ->where('reference', 'like', 'A%')
            ->with(['delegation', 'users']);

        if ($this->shouldShowAllDelegations()) {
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
                // 1. Recherche exacte si l'utilisateur tape "A..."
                if (str_starts_with($search, 'A')) {
                    $query->where('reference', 'like', $search . '%');
                }
                // 2. Recherche standard avec préfixe SC
                else {
                    $query->where('reference', 'like', 'A' . $search . '%');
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
}
