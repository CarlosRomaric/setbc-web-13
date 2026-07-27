<?php

namespace App\Http\Livewire\Year;

use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;


class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;
    //permet de masquer le champ de recherche par defaut
    public bool $showSearch = false;


    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetPurchaseTable' => 'resetTable',
        'triggerExport' => 'exportSelected',
    ];

    public $year;
    public $agribusiness_id;
    public $selectedTypePurchase = 'TOUT';

    // Propriétés pour les filtres multi-critères
    public $startDate;
    public $endDate;
    public $speculationFilter;
    public $paymentStatusFilter;
    public $searchText;

    // Propriété pour les filtres avancés (multi-critères) - identique à Purchase/PurchaseTable
    public $advancedFilters = [];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    public function exportSelected()
    {
        $queryPurchase = [
            'userId' => auth()->user()->id,
            'year_id' => $this->year->id,
            'purchase_type' => $this->selectedTypePurchase,
            'user_id' => auth()->user()->id,
        ];


        if (!is_null(session()->get('agribusiness_id'))) {
            $queryPurchase['agribusiness_id'] = session()->get('agribusiness_id');
        }


        $this->emit('openModal', 'year.purchase-excel', ['queryPurchase' => $queryPurchase]);
    }

    public function applyAdvancedFilters($filters)
    {
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters()
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        $this->searchText = null;
    }

    public function resetTable()
    {
        // Réinitialiser tous les filtres et revenir à l'état d'origine
        $this->advancedFilters = [];
        $this->selectedTypePurchase = 'TOUT';
        $this->startDate = null;
        $this->endDate = null;
        $this->searchText = null;
        $this->setPage(1);
    }

    public function columns(): array
    {
        return [
            Column::make('Reférence', 'reference')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),
            Column::make('Date', 'created_at')
                ->format(function ($value, $column, $row) {
                    return date('d-m-Y', strtotime($row->created_at));
                }),
            Column::make('Quantité achetée (Kg)/ spéculation', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.quantity', compact('row'));
                })->addClass('text-center'),
            Column::make("Type d'achat/statut", 'origin')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.origin', compact('row'));
                }),
            Column::make('Mode de paiement', 'gateway')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.payment-method', compact('row'));
                }),
            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    // return format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    //     return $total + $item->amount;
                    // }, 0));
                    return format_amount($row->purchaseItems->sum('amount'));
                }),
            Column::make('Montant réglé : carte / espèce (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.amount', compact('row'));
                }),
            Column::make('Producteur', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullname', compact('row'));
                })
                ->asHtml(),
            Column::make('Délégué', 'id')
                ->format(function ($value, $column, $row) {
                    //return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                    return view('backend.purchase.fullnameDelegue', compact('row'));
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

                    if (Gate::check('ACHAT DETAIL')) {

                        $nameTwo = "Consulter";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                        $nameFive = "Imprimer";
                        $linkFive = 'year.purchase-print';
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'nameFive', 'linkFive',  'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        session()->put('agribusiness_id', auth()->user()->agribusiness_id);
        $agribusiness_id = session()->get('agribusiness_id');

        $year_id = $this->year->id;
        $year_purchase_id = $this->year->id;

        $user_type = auth()->user()->type;

        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = auth()->user()->agribusiness->id;
        } else {
            $agribusiness_id = $this->agribusiness_id;
        }

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::first()->id;
        }

        if ($speculation_id !== 'tout') {
            $year_id = Year::where('speculation_id', $speculation_id)->get()->first()->id;
        } else {
            $years = Year::get()->pluck('id')->toArray();
            $year_id = $years;
        }

        $year_id = $this->year->id;

        // Construction de la query de base selon le type d'utilisateur
        if (auth()->user()->type == "DELEGATION") {
            $query = $this->handleDelegationType($year_purchase_id);
        } elseif (auth()->user()->type == "CONSEIL") {
            $query = $this->handleConseilType();
        } elseif (isset($year_purchase_id) && !is_null($year_purchase_id) && auth()->user()->isAdmin()) {
            $query = $this->handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id);
        } elseif (isset($year_id) && !is_null($year_id) && auth()->user()->isAdmin()) {
            $query = $this->handleAdminWithYear($year_id);
        } elseif (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            $query = $this->handleAgribusiness($agribusiness_id);
        } elseif (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $query = $this->handleAdminDeveloperAgent();
        } elseif (isset($year_purchase_id) && !is_null($year_purchase_id)) {
            $query = $this->handleUserWithYearPurchase($year_purchase_id);
        } else {
            $query = $this->defaultPurchaseQuery();
        }

        // Application des filtres multi-critères
        $query->when($this->startDate, function ($q, $startDate) {
            $q->whereDate('created_at', '>=', $startDate);
        })
        ->when($this->endDate, function ($q, $endDate) {
            $q->whereDate('created_at', '<=', $endDate);
        });

        // Application du filtre type d'achat
        $this->applyTypePurchaseFilter($query);

        // Application de la recherche textuelle
        $this->applySearchFilters($query);

        return $query;
    }


    private function handleDelegationType($year_purchase_id): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->latest('created_at');

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {
            $purchases->where('year_id', $year_purchase_id);
        } else {
            $purchases->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });
        }

        $purchases->whereHas('user', function ($query) {
            $query->whereHas('agribusiness', function ($query) {
                $query->where('delegation_id', '=', auth()->user()->delegation_id);
            });
        });

        return $purchases;
    }

    private function handleConseilType(): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->latest('created_at');

        if (!is_null(session()->get('agribusiness_id'))) {
            $purchases->whereHas('user', function ($q) {
                $q->where('agribusiness_id', session()->get('agribusiness_id'));
            });
        }
        $purchases->where('year_id', $this->year->id);

        return $purchases;
    }

    private function handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id): Builder
    {
        if ($year_purchase_id == 0) {
            $year_purchase_id = Year::where('state', 1)->pluck('id')->toArray();
        }


        $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->latest('created_at')
            ->whereIn('year_id', $year_purchase_id)
            ->WhereIn('user_id', $users);

        return $purchases;
    }

    private function handleAdminWithYear($year_id): Builder
    {
        $users = User::where('agribusiness_id', session()->get('agribusiness_id'))->where('type', 'delegue')->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->whereIn('user_id', $users)
            ->latest('created_at')
            ->where('year_id', '=', $this->year->id);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::where('agribusiness_id', $agribusiness_id)->where('type', 'delegue')->pluck('id')->toArray();

        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->where('year_id', $this->year->id)
            ->latest('created_at')
            ->WhereIn('user_id', $users);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::query()
            ->where('year_id', $this->year->id)
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->latest('created_at');

        return $purchases;
    }

    private function handleUserWithYearPurchase($year_purchase_id): Builder
    {

        $purchases = Purchase::with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->where('year_id', $this->year->id)
            ->latest('created_at')
            ->whereHas('user.agribusiness', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
            });

        return $purchases;
    }

    private function defaultPurchaseQuery(): Builder
    {
        $purchases = Purchase::query()
            ->where('year_id', '=', $this->year->id)
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->latest('created_at')
            ->whereHas('user', function ($query) {
                $query->whereHas('agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                });
            });

        return $purchases;
    }

    /**
     * Applique les filtres de recherche textuelle
     */
    private function applySearchFilters($query)
    {
        $search = $this->searchText;

        // Application de la recherche textuelle générale
        if ($search) {
            $phoneSearch = preg_replace('/[^0-9]/', '', $search);

            $query->where(function($q) use ($search, $phoneSearch) {
                $q->where('purchases.reference', 'like', '%' . $search . '%')
                    ->orWhere('purchases.type', 'like', '%' . $search . '%')
                    ->orWhere('purchases.origin', 'like', '%' . $search . '%')
                    ->orWhere('purchases.status', 'like', '%' . $search . '%')
                    ->orWhere('purchases.certifications', 'like', '%' . $search . '%')
                    ->orWhereHas('purchaseItems', function ($q) use ($search) {
                        $q->where('purchase_items.code', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('farmer', function ($q) use ($search, $phoneSearch) {
                        $q->where(function($subQ) use ($search, $phoneSearch) {
                            $subQ->where('farmers.lastname', 'like', '%' . $search . '%')
                                ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw("farmers.phone LIKE ?", [$phoneSearch . '%'])
                                ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                                ->orWhere('farmers.delegation', 'like', '%' . $search . '%');
                        });
                    })
                    ->orWhereHas('user', function ($q) use ($search, $phoneSearch) {
                        $q->where(function($subQ) use ($search, $phoneSearch) {
                            $subQ->where('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw("users.phone LIKE ?", [$phoneSearch . '%'])
                                ->orWhere('users.email', 'like', '%' . $search . '%')
                                ->orWhere('users.username', 'like', '%' . $search . '%');
                        });
                    })
                    ->orWhereHas('year', function ($q) use ($search) {
                        $q->where('years.name', 'like', '%' . $search . '%')
                            ->orWhere('years.price', 'like', '%' . $search . '%');
                    });
            });
        }

        // Application des filtres avancés multi-critères (identique à Purchase/PurchaseTable)
        if (!empty($this->advancedFilters)) {
            foreach ($this->advancedFilters as $filter => $value) {
                if (empty($value)) continue;

                switch ($filter) {
                    case 'reference':
                        $query->where('purchases.reference', 'like', '%' . $value . '%');
                        break;
                    case 'type_achat':
                        if ($value === 'TOUT') {
                            break;
                        }
                        switch ($value) {
                            case 'VENTE DIRECTE':
                                $query->whereDoesntHave('depotventes');
                                break;
                            case 'DEPOT VENTE':
                                $query->whereHas('depotventes');
                                break;
                            case 'PAIEMENT EN ATTENTE':
                                $query->where('status', 'IMPAYE');
                                break;
                            case 'PAIEMENT EFFECTUÉ':
                                $query->where('status', 'PAYE');
                                break;
                            case 'PAIEMENT NON EFFECTUÉ':
                                $query->whereNull('status');
                                break;
                        }
                        break;
                    case 'periode':
                        if (is_array($value)) {
                            $startDate = $value['start'] ?? null;
                            $endDate = $value['end'] ?? null;
                            
                            if ($startDate) {
                                $query->whereDate('purchases.created_at', '>=', $startDate);
                            }
                            if ($endDate) {
                                $query->whereDate('purchases.created_at', '<=', $endDate);
                            }
                        }
                        break;
                    case 'delegue_nom':
                        $query->whereHas('user', function ($q) use ($value) {
                            $q->where('users.lastname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'delegue_prenom':
                        $query->whereHas('user', function ($q) use ($value) {
                            $q->where('users.firstname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'delegue_telephone':
                        $phoneValue = preg_replace('/[^0-9]/', '', $value);
                        $query->whereHas('user', function ($q) use ($phoneValue) {
                            $q->whereRaw("users.phone LIKE ?", [$phoneValue . '%']);
                        });
                        break;
                    case 'producteur_nom':
                        $query->whereHas('farmer', function ($q) use ($value) {
                            $q->where('farmers.lastname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'producteur_prenom':
                        $query->whereHas('farmer', function ($q) use ($value) {
                            $q->where('farmers.firstname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'producteur_telephone':
                        $phoneValue = preg_replace('/[^0-9]/', '', $value);
                        $query->whereHas('farmer', function ($q) use ($phoneValue) {
                            $q->whereRaw("farmers.phone LIKE ?", [$phoneValue . '%']);
                        });
                        break;
                }
            }
        }
    }

    /**
     * Applique le filtre par type d'achat
     */
    private function applyTypePurchaseFilter($query)
    {
        if ($this->selectedTypePurchase === 'TOUT') {
            return;
        }

        if ($this->selectedTypePurchase === 'VENTE DIRECTE') {
            $query->whereDoesntHave('depotventes');
        }

        if ($this->selectedTypePurchase === 'DEPOT VENTE') {
            $query->whereHas('depotventes');
        }

        if ($this->selectedTypePurchase === 'PAIEMENT EN ATTENTE') {
            $query->where('status', 'IMPAYE');
        }

        if ($this->selectedTypePurchase === 'PAIEMENT EFFECTUÉ') {
            $query->where('status', 'PAYE');
        }

        if ($this->selectedTypePurchase === 'PAIEMENT NON EFFECTUÉ') {
            $query->whereNull('status');
        }
    }
}
