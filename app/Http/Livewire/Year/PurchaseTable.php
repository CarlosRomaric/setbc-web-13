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

    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    public $year;
    public $agribusiness_id;
    public $selectedTypePurchase;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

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
            Column::make('Quantité achetée (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.quantity', compact('row'));
                })->addClass('text-center'),
            Column::make("Type d'achat/statut", 'origin')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.origin', compact('row'));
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

        if (auth()->user()->type == "DELEGATION") {
            return $this->handleDelegationType($year_purchase_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        if (auth()->user()->type == "CONSEIL") {
            return $this->handleConseilType()->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        if (isset($year_id) && !is_null($year_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYear($year_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            //access cooperative
            return $this->handleAgribusiness($agribusiness_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $this->handleAdminDeveloperAgent()->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {

            return $this->handleUserWithYearPurchase($year_purchase_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }

        return $this->defaultPurchaseQuery()->when($this->getFilter('start_date'), function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })->when($this->getFilter('end_date'), function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        });
    }


    private function handleDelegationType($year_purchase_id): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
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

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleConseilType(): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at');

        if (!is_null(session()->get('agribusiness_id'))) {
            $purchases->whereHas('user', function ($q) {
                $q->where('agribusiness_id', session()->get('agribusiness_id'));
            });
        }
        $purchases->where('year_id', $this->year->id);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id): Builder
    {
        if ($year_purchase_id == 0) {
            $year_purchase_id = Year::where('state', 1)->pluck('id')->toArray();
        }


        $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at')
            ->whereIn('year_id', $year_purchase_id)
            ->WhereIn('user_id', $users);


        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAdminWithYear($year_id): Builder
    {
        $users = User::where('agribusiness_id', session()->get('agribusiness_id'))->where('type', 'delegue')->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->whereIn('user_id', $users)
            ->latest('created_at')
            ->where('year_id', '=', $this->year->id);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::where('agribusiness_id', $agribusiness_id)->where('type', 'delegue')->pluck('id')->toArray();

        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->where('year_id', $this->year->id)
            ->latest('created_at')
            ->WhereIn('user_id', $users);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::query()
            ->where('year_id', $this->year->id)
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at');


        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleUserWithYearPurchase($year_purchase_id): Builder
    {

        $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
            ->where('year_id', $this->year->id)
            ->latest('created_at')
            ->whereHas('user.agribusiness', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
            });

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function defaultPurchaseQuery(): Builder
    {
        $purchases = Purchase::query()
            ->where('year_id', '=', $this->year->id)
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at')
            ->whereHas('user', function ($query) {
                $query->whereHas('agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                });
            });

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function applySearchFilters($query)
    {
        $search = $this->getFilter('search');
        if ($search) {
            $phoneSearch = preg_replace('/[^0-9]/', '', $search); // Extract only digits for phone search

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
                                ->orWhereRaw("farmers.phone LIKE ?", [$phoneSearch . '%']) // Use prefix search for phone numbers
                                ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                                ->orWhere('farmers.delegation', 'like', '%' . $search . '%');
                        });
                    })
                    ->orWhereHas('user', function ($q) use ($search, $phoneSearch) {
                        $q->where(function($subQ) use ($search, $phoneSearch) {
                            $subQ->where('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw("users.phone LIKE ?", [$phoneSearch . '%']) // Use prefix search for phone numbers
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
    }

    private function applySelectedTypePurchaseFilter($query)
    {

        if ($this->selectedTypePurchase === 'TOUT') {
            // Pas de filtre, on retourne tous les éléments
            return $query;
        }

        if ($this->selectedTypePurchase === 'VENTE DIRECTE') {
            // Transactions sans "depotventes"
            $query->whereDoesntHave('depotventes');
        }

        if ($this->selectedTypePurchase === 'DEPOT VENTE') {
            // Transactions ayant "depotventes"
            $query->whereHas('depotventes');
        }

        if ($this->selectedTypePurchase === 'PAIEMENT EN ATTENTE') {
            // Statut "IMPAYE" ou NULL (attente de paiement)
            $query->where(function ($subQuery) {
                $subQuery->where('status', 'IMPAYE');
            });
        }

        if ($this->selectedTypePurchase === 'PAIEMENT EFFECTUÉ') {
            // Statut "PAYE"
            $query->where('status', 'PAYE');
        }

        if ($this->selectedTypePurchase === 'PAIEMENT NON EFFECTUÉ') {
            // Statut "IMPAYE" ou NULL (attente de paiement)
            $query->where(function ($subQuery) {
                $subQuery->whereNull('status');
            });
        }
    }
}
