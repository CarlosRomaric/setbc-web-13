<?php

namespace App\Http\Livewire\Purchase;

use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Speculation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PurchaseUserTable extends DataTableComponent
{
    use LivewireAlert;
    public $selectedTypePurchase;
    public $agribusiness_id;
    public $year_id;
    public $year;
    public $delegueId;

    protected $listeners = [
            'refreshList' => 'query'
        ];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->selectedTypePurchase = 'TOUT';
    }

    public function getTypePurchase($value)
    {
        $this->selectedTypePurchase = $value;
        //dd($this->selectedTypePurchase);
    }

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'purchases';

    public function exportSelected()
    {


        $queryPurchase = [
            'userId'=> auth()->user()->id,
            'year_id' => $this->year_id,
            'purchase_type' => $this->selectedTypePurchase,
        ];


        if (!is_null(session()->get('agribusiness_id'))) {
            $queryPurchase['agribusiness_id'] = session()->get('agribusiness_id');
        }


        $this->emit('openModal', 'purchase.purchase-excel', ['queryPurchase' => $queryPurchase]);

    }

    public function getDataForExcel(){
            $data = [];

            if($this->query()->get()->count()>0){
                foreach ($this->query()->get() as $row) {
                    if($row->status == 'PAYE'){
                        $status = 'PAIEMENT EFFECTUÉ';
                    }else{
                        $status = 'PAIEMENT EN ATTENTE';
                    }
                    $data[]=[
                        'Ref/Date'=>$row->reference.' / '. date_format_fr($row->created_at),
                        'Quantité achetée (Kg)'=>$row->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->weight;
                        }, 0),
                        'Type d\'achat/statut'=>$row->origin.' - '.$status,
                        'Coût (FCFA)'=>format_amount($row->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->amount;
                        }, 0)),
                        'Montant réglé : carte / espèce (FCFA)'=>format_amount($row->amount_push).' / '.format_amount($row->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->amount;
                        }, 0) - $row->amount_push),
                        'Producteur'=>$row->farmer->lastname.' '.$row->farmer->firstname.' '.$row->farmer->phone,
                        'Délégué'=>$row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                    ];
                }
            }else{
                $data[]=[
                    'Ref/Date'=>'',
                    'Quantité achetée (Kg)'=>'',
                    'Type d\'achat/statut'=>'',
                    'Coût (FCFA)'=>'',
                    'Montant réglé : carte / espèce (FCFA)'=>'',
                    'Producteur'=>'',
                    'Délégué'=>'',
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
            Column::make('Ref / Date')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),
            Column::make('Quantité achetée (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                    $data = $row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0);
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make("Type d'achat/statut", 'origin')
            ->format(function ($value, $column, $row) {
                return view('backend.purchase.origin', compact('row'));
            }),

            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    $data = format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Montant réglé: PUSH / Espèce (FCFA)', 'amount_push')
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
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('ACHAT DETAIL')) {
                        $nameTwo = "Détails";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    /*
    public function query(): Builder
    {
        $year_purchase_id = session()->get('year_purchase_id');
    
        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {

            return Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
            ->whereHas('farmer', function ($query) {
                $query->where('user_id', '=', session()->get('user_id'));
            })
            ->where('year_id', '=', session()->get('year_purchase_id'))
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference','like','%'.$search.'%');
                $query->orWhere('created_at','like','%'.$search.'%');
               
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->where('firstname', 'like', '%'.$search.'%');
                    $query->where('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });

            });
        }
        
        return Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
            ->whereHas('farmer', function ($query) {
                $query->where('user_id', '=', session()->get('user_id'));
            })
           	->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference','like','%'.$search.'%');
                $query->orWhere('created_at','like','%'.$search.'%');
                
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->where('firstname', 'like', '%'.$search.'%');
                    $query->where('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
            });
    }
    */

    
    public function query(): Builder
    {
        $user_type = auth()->user()->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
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
            $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
        } else {
            $years = Year::where('state', 1)->get()->pluck('id')->toArray();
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
            ->where('user_id', $this->delegueId)
            ->latest('created_at');

        if (!is_null(session()->get('agribusiness_id'))) {
            $purchases->whereHas('user', function ($q) {
                $q->where('agribusiness_id', session()->get('agribusiness_id'));
                $q->where('type', 'delegue');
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
            $year_purchase_id = Year::where('state', 1)->pluck('id')->toArray();
        }

        if (!is_array($year_purchase_id)) {
            $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
            $purchases = Purchase::query()
                ->with('user', 'farmer', 'purchaseItems', 'year')
                ->latest('created_at')
                ->where('year_id', '=', $year_purchase_id)
                ->WhereIn('user_id', $users);
        } else {
            $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
            $purchases = Purchase::query()
                ->with('user', 'farmer', 'purchaseItems', 'year')
                ->latest('created_at')
                ->whereIn('year_id', $year_purchase_id)
                ->WhereIn('user_id', $users);
        }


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
            ->where('year_id', '=', $year_id);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::where('agribusiness_id', $agribusiness_id)->where('type', 'delegue')->pluck('id')->toArray();

        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->where('year_id', $this->year_id)
            ->latest('created_at')
            ->WhereIn('user_id', $users);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->where('user_id', $this->delegueId)
            ->latest('created_at')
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
            $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
                ->whereIn('year_id', $this->year_id)
                ->where('user_id', $this->delegueId)
                ->latest('created_at')
                ->whereHas('user.agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                });
        } else {
            $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
                ->where('year_id', $this->year_id)
                ->where('user_id', $this->delegueId)
                ->latest('created_at')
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
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->where('user_id',$this->delegueId)
            ->latest('created_at')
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
        $query->when($this->getFilter('search'), function ($query, $search) {
            $query->where('reference', 'like', '%' . $search . '%')
                ->orWhere('type', 'like', '%' . $search . '%')
                ->orWhere('origin', 'like', '%' . $search . '%')
                ->orWhere('status', 'like', '%' . $search . '%')
                ->orWhere('certifications', 'like', '%' . $search . '%')
                ->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%' . $search . '%');
                })
                ->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%' . $search . '%')
                        ->orWhere('firstname', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%')
                        ->orWhere('residence', 'like', '%' . $search . '%')
                        ->orWhere('delegation', 'like', '%' . $search . '%');
                })
                ->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%' . $search . '%')
                        ->orWhere('firstname', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%')
                        ->orWhere('username', 'like', '%' . $search . '%');
                })
                ->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%' . $search . '%')
                        ->orWhere('price', 'like', '%' . $search . '%');
                });
        });
    }

    private function applySelectedTypePurchaseFilter($query)
    {
        /*
        if ($this->selectedTypePurchase !== 'TOUT') {

            if ($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ') {
                $query->where('status', 'PAYE');
            }

            if ($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE') {
                $query->where('status', 'IMPAYE');

            }
            if ($this->selectedTypePurchase == 'DEPOT VENTE') {
                $query->with('depotventes')
                    ->whereHas('depotventes', function ($query) {
                        $query->where('depotventes.status', '<>', 1);
                    });
            }
        }
        */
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
                $subQuery->where('status', 'IMPAYE')
                         ->orWhereNull('status');
            });
        }
    
        if ($this->selectedTypePurchase === 'PAIEMENT EFFECTUÉ') {
            // Statut "PAYE"
            $query->where('status', 'PAYE');
        }
    }
}
