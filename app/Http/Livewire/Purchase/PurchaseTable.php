<?php

namespace App\Http\Livewire\Purchase;

use Redis;
use Swift;
use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Depotvente;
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
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;

    //permet de masquer le champ de recherche par defaut
    public bool $showSearch = false;

    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    public $selectedTypePurchase;
    public $agribusiness_id;
    public $year_id;
    public $year;
    public $advancedFilters = [];

    protected $queryString = [
        'agribusiness_id' => ['except' => ''],
    ];

    protected $listeners = [
        'refreshList' => 'query',
        'getTypePurchase' => 'getTypePurchase',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetPurchaseTable' => 'resetTable',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];


    protected string $tableName = 'purchases';

    public function __construct()
    {
        parent::__construct();
        $this->selectedTypePurchase = 'TOUT';
    }

    public function mount()
    {
        // Read agribusiness_id from query parameter if present
        if (request()->has('agribusiness_id')) {
            $this->agribusiness_id = request()->get('agribusiness_id');
        }
    }



    public function getTypePurchase($value)
    {
        $this->selectedTypePurchase = $value;
        $this->setPage(1);
    }

    public function applyAdvancedFilters($filters)
    {
        // Stocker les filtres dans une propriété pour les utiliser dans la requête
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters()
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        // Réinitialiser d'autres propriétés potentiellement affectées par les filtres
        $this->search = null;
    }

    public function resetTable()
    {
        // Réinitialiser tous les filtres et revenir à l'état d'origine
        $this->advancedFilters = [];
        $this->selectedTypePurchase = 'TOUT'; // Valeur par défaut
        $this->setPage(1);
        $this->search = null;

        // Réinitialiser les filtres de date si présents
        if (property_exists($this, 'filters')) {
            $this->resetFilters();
        }

        // Réinitialiser la recherche et forcer le rafraîchissement
        $this->fill(['search' => '']);
    }

    public function exportSelected()
    {
        $queryPurchase = [
            'userId' => auth()->user()->id,
            'year_id' => $this->year_id,
            'purchase_type' => $this->selectedTypePurchase,
            'user_id' => auth()->user()->id,
        ];


        // Prioritize query parameter over session
        $agribusiness_id = !empty($this->agribusiness_id) ? $this->agribusiness_id : session()->get('agribusiness_id');
        if (!is_null($agribusiness_id)) {
            $queryPurchase['agribusiness_id'] = $agribusiness_id;
        }

        $this->emit('openModal', 'purchase.purchase-excel', ['queryPurchase' => $queryPurchase]);
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {
            if ($row->status == 'PAYE') {

                $status = 'PAIEMENT EFFECTUÉ';
            } elseif (!empty($row->depotventes->toArray())) {

                $status = 'DEPOT VENTE';
            } else {

                $status = 'PAIEMENT EN ATTENTE';
            }

            $data[] = [
                'Ref/Date' => $row->reference . ' / ' . date_format_fr($row->created_at),
                'Quantité achetée (Kg)' => $row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Type d\'achat/statut' => $row->origin . ' - ' . $status,
                'Coût (FCFA)' => format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)),
                'Montant réglé : carte / espèce (FCFA)' => format_amount($row->amount_push) . ' / ' . format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0) - $row->amount_push),
                'Producteur' => $row->farmer->lastname . ' ' . $row->farmer->firstname . ' ' . $row->farmer->phone,
                'Délégué' => $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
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
            Column::make('Reférence', 'reference')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),
            Column::make('Date de paiement', 'created_at')
                ->format(function ($value, $column, $row) {
                    return (!empty($row->date_paiement)) ? date('d-m-Y', strtotime($row->created_at)) : 'N/A';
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
                    if ($row->purchaseItems->isEmpty()) {
                        // Get the Redis instance
                        $redis = app('redis');

                        // Check if the Redis key exists
                        $redisKey = $row->reference . ':amount';
                        if ($redis->exists($redisKey)) {
                            return format_amount($redis->get($redisKey));
                        } else {
                            return format_amount(0);
                        }
                    } else {
                        return format_amount($row->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->amount;
                        }, 0));
                    }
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
            Column::make('Date d\'échéance', 'id')
                ->format(function ($value, $column, $row) {
                    if (!empty($row->depotventes->toArray())) {
                        $depotvente = Depotvente::where('purchase_id', $row->id)->first();
                        return date('d-m-Y', strtotime($depotvente->due_date));
                    } else {
                        return "";
                    }
                }),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('ACHAT DETAIL')) {

                        $nameTwo = "Consulter";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                        $nameSix = "Reclamation";
                        $linkSix = "Livewire.emit('openModal', 'reclamation.reclamation-component', { purchaseId: '" . $row->id . "' })";
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row', 'nameSix', 'linkSix'));
                    }
                    return null;
                })
        ];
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


    public function query(): Builder
    {
        $user_type = auth()->user()->type;
        // Prioritize query parameter, then session, then user's agribusiness
        if (!empty($this->agribusiness_id)) {
            $agribusiness_id = $this->agribusiness_id;
        } elseif (in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = session()->get('agribusiness_id');
        } elseif (!in_array($user_type, ['ADMIN', 'DEVELOPER', 'PANELYS'])) {
            $agribusiness_id = auth()->user()->agribusiness->id;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::first()->id;
        }

        $year_purchase_id = session()->get('year_purchase_id');
        if ($speculation_id !== 'tout') {
            $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->first()->id; // Use first() instead of get()->first()
        } else {
            $years = Year::where('state', 1)->pluck('id')->toArray(); // Use pluck instead of get()->pluck()
            $this->year_id = $years;
        }


        $year_id = $this->year_id;
        if (auth()->user()->type == "DELEGATION") {
            return $this->handleDelegationType($year_purchase_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->type == "CONSEIL") {
            return $this->handleConseilType()->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (isset($year_id) && !is_null($year_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYear($year_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            //access cooperative
            return $this->handleAgribusiness($agribusiness_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            return $this->handleAdminDeveloperAgent()->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {

            return $this->handleUserWithYearPurchase($year_purchase_id)->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        return $this->defaultPurchaseQuery()->when($this->getFilter('start_date'), function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }

    private function handleDelegationType($year_purchase_id): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date' // Add depotventes to avoid additional queries
            ])
            ->orderByDesc('created_at');

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {
            $purchases->where('year_id', $year_purchase_id);
        } else {
            $purchases->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });
        }

        // If agribusiness_id is specified (from query param), filter by it instead of showing all delegation
        if (!empty($this->agribusiness_id)) {
            $purchases->whereHas('user', function ($query) {
                $query->where('agribusiness_id', $this->agribusiness_id);
            });
        } else {
            $purchases->whereHas('user', function ($query) {
                $query->whereHas('agribusiness', function ($query) {
                    $query->where('delegation_id', '=', auth()->user()->delegation_id);
                });
            });
        }

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleConseilType(): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ])
            ->orderByDesc('created_at');

        // Prioritize query parameter over session
        $agribusiness_id = !empty($this->agribusiness_id) ? $this->agribusiness_id : session()->get('agribusiness_id');
        if (!is_null($agribusiness_id)) {
            $purchases->whereHas('user', function ($q) use ($agribusiness_id) {
                $q->where('agribusiness_id', $agribusiness_id);
            });
        }

        if (is_array($this->year_id)) {
            $purchases->whereIn('year_id', $this->year_id);
        } else {
            $purchases->where('year_id', $this->year_id);
        }

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }
    private function handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id): Builder
    {
        if ($year_purchase_id == 0) {
            $year_purchase_id = Year::select('id')->where('state', 1)->pluck('id')->toArray();
        }

        $users = User::select('id')->where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();

        if (!is_array($year_purchase_id)) {
            $purchases = Purchase::select([
                    'purchases.id',
                    'purchases.reference',
                    'purchases.type',
                    'purchases.origin',
                    'purchases.status',
                    'purchases.certifications',
                    'purchases.amount_push',
                    'purchases.cash_amount',
                    'purchases.created_at',
                    'purchases.date_paiement',
                    'purchases.year_id',
                    'purchases.user_id',
                    'purchases.farmer_id',
                    'purchases.reference_synchro'
                ])
                ->whereIn('user_id', $users)
                ->where('year_id', '=', $year_purchase_id)
                ->orderByDesc('created_at')
                ->with([
                    'user:id,firstname,lastname,phone',
                    'farmer:id,firstname,lastname,phone',
                    'year:id,name',
                    'purchaseItems:id,purchase_id,weight,amount,code',
                    'depotventes:id,purchase_id,due_date'
                ]);
        } else {
            $purchases = Purchase::select([
                    'purchases.id',
                    'purchases.reference',
                    'purchases.type',
                    'purchases.origin',
                    'purchases.status',
                    'purchases.certifications',
                    'purchases.amount_push',
                    'purchases.cash_amount',
                    'purchases.created_at',
                    'purchases.date_paiement',
                    'purchases.year_id',
                    'purchases.user_id',
                    'purchases.farmer_id',
                    'purchases.reference_synchro'
                ])
                ->whereIn('user_id', $users)
                ->whereIn('year_id', $year_purchase_id)
                ->orderByDesc('created_at')
                ->with([
                    'user:id,firstname,lastname,phone',
                    'farmer:id,firstname,lastname,phone',
                    'year:id,name',
                    'purchaseItems:id,purchase_id,weight,amount,code',
                    'depotventes:id,purchase_id,due_date'
                ]);
        }


        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }


    private function handleAdminWithYear($year_id): Builder
    {
        // Prioritize query parameter over session
        $agribusiness_id = !empty($this->agribusiness_id) ? $this->agribusiness_id : session()->get('agribusiness_id');

        $users = User::select('id')
                     ->where('agribusiness_id', $agribusiness_id)
                     ->where('type', 'delegue')
                     ->pluck('id')
                     ->toArray();

        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->whereIn('user_id', $users)
            ->where('year_id', '=', $year_id)
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::select('id')
                     ->where('agribusiness_id', $agribusiness_id)
                     ->where('type', 'delegue')
                     ->pluck('id')
                     ->toArray();

        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->whereIn('user_id', $users)
            ->where('year_id', $this->year_id)
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ])
            ->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleUserWithYearPurchase($year_purchase_id): Builder
    {
        if (is_array($this->year_id)) {
            $purchases = Purchase::select([
                    'purchases.id',
                    'purchases.reference',
                    'purchases.type',
                    'purchases.origin',
                    'purchases.status',
                    'purchases.certifications',
                    'purchases.amount_push',
                    'purchases.cash_amount',
                    'purchases.created_at',
                    'purchases.date_paiement',
                    'purchases.year_id',
                    'purchases.user_id',
                    'purchases.farmer_id',
                    'purchases.reference_synchro'
                ])
                ->whereIn('year_id', $this->year_id)
                ->orderByDesc('created_at')
                ->with([
                    'user:id,firstname,lastname,phone',
                    'farmer:id,firstname,lastname,phone',
                    'year:id,name',
                    'purchaseItems:id,purchase_id,weight,amount,code',
                    'depotventes:id,purchase_id,due_date'
                ])
                ->whereHas('user.agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                });
        } else {
            $purchases = Purchase::select([
                    'purchases.id',
                    'purchases.reference',
                    'purchases.type',
                    'purchases.origin',
                    'purchases.status',
                    'purchases.certifications',
                    'purchases.amount_push',
                    'purchases.cash_amount',
                    'purchases.created_at',
                    'purchases.date_paiement',
                    'purchases.year_id',
                    'purchases.user_id',
                    'purchases.farmer_id',
                    'purchases.reference_synchro'
                ])
                ->where('year_id', $this->year_id)
                ->orderByDesc('created_at')
                ->with([
                    'user:id,firstname,lastname,phone',
                    'farmer:id,firstname,lastname,phone',
                    'year:id,name',
                    'purchaseItems:id,purchase_id,weight,amount,code',
                    'depotventes:id,purchase_id,due_date'
                ])
                ->whereHas('user.agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                });
        }



        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function defaultPurchaseQuery(): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ])
            ->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            })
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

        // Appliquer les filtres de recherche générale
        if ($search) {
            // Pour les recherches de numéros de téléphone, on privilégie la recherche par préfixe
            // qui utilise efficacement les index
            $phoneSearch = preg_replace('/[^0-9]/', '', $search); // Ne garder que les chiffres pour la recherche de téléphone

            $query->where(function($q) use ($search, $phoneSearch) {
                $q->where('purchases.reference', 'like', '%' . $search . '%')
                    ->orWhere('purchases.type', 'like', '%' . $search . '%')
                    ->orWhere('purchases.origin', 'like', '%' . $search . '%')
                    ->orWhere('purchases.status', 'like', '%' . $search . '%')
                    ->orWhere('purchases.certifications', 'like', '%' . $search . '%')
                    ->orWhereHas('purchaseItems', function ($q) use ($search) {
                        $q->where('purchase_items.code', 'like', '%' . $search . '%'); // Spécifier le nom de la table
                    })
                    ->orWhereHas('farmer', function ($q) use ($search, $phoneSearch) {
                        $q->where(function($subQ) use ($search, $phoneSearch) {
                            $subQ->where('farmers.lastname', 'like', '%' . $search . '%')
                                ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw("farmers.phone LIKE ?", [$phoneSearch . '%']) // Recherche par préfixe pour les numéros de téléphone
                                ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                                ->orWhere('farmers.delegation', 'like', '%' . $search . '%');
                        });
                    })
                    ->orWhereHas('user', function ($q) use ($search, $phoneSearch) {
                        $q->where(function($subQ) use ($search, $phoneSearch) {
                            $subQ->where('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw("users.phone LIKE ?", [$phoneSearch . '%']) // Recherche par préfixe pour les numéros de téléphone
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

        // Appliquer les filtres avancés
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

    private function applySelectedTypePurchaseFilter($query)
    {
        if ($this->selectedTypePurchase === 'TOUT') {
            return $query;
        }

        switch ($this->selectedTypePurchase) {
            case 'VENTE DIRECTE':
                // Transactions sans "depotventes"
                $query->whereDoesntHave('depotventes');
                break;
            case 'DEPOT VENTE':
                // Transactions ayant "depotventes"
                $query->whereHas('depotventes');
                break;
            case 'PAIEMENT EN ATTENTE':
                // Statut "IMPAYE" ou NULL (attente de paiement)
                $query->where('status', 'IMPAYE');
                break;
            case 'PAIEMENT EFFECTUÉ':
                // Statut "PAYE"
                $query->where('status', 'PAYE');
                break;
            case 'PAIEMENT NON EFFECTUÉ':
                // Statut "IMPAYE" ou NULL (attente de paiement)
                $query->whereNull('status');
                break;
        }
    }
}
