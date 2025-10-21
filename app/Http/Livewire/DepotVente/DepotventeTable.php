<?php

namespace App\Http\Livewire\DepotVente;

use Carbon\Carbon;
use App\Models\Year;
use Livewire\Component;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class DepotventeTable extends DataTableComponent
{
    use LivewireAlert;

    public $year;
    public $year_id;

    protected string $tableName = 'depotventes';
    protected $listeners = ['refreshList' => 'query'];

    public array $bulkActions = [
        'exportSelected' => 'Export en excel',
    ];

    public function mount()
    {
        $this->year = (new GetSelectedYear())->run();
    }

    public function exportSelected()
    {
        $queryDepotVente = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];
        
        $this->emit('openModal', 'depot-vente.depot-vente-excel', ['queryDepotVente' => $queryDepotVente]);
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

    public function getDataForExport()
    {
        $data = [];
        $statusPaiement = '';
        foreach ($this->query()->get() as $row) {
            if ($row->status == "1") {
                $statusPaiement = "Paiement effectué";
            } else {
                $statusPaiement = "Paiement non effectué";
            }

            $data[] = [
                'Date transaction' => date("d-m-Y", strtotime($row->purchase->created_at)),
                'Heure transaction' => date("H:i:s", strtotime($row->purchase->created_at)),
                'Réference' => $row->purchase->reference,
                'producteur' => $row->farmer->civility . " " . $row->farmer->lastname . " " . $row->farmer->firstname . " " . $row->farmer->phone,  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Montant' => format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)) . '  FCFA',
                'Statut de paiement' => $statusPaiement,
                'Quantité achetée (Kg)' => $row->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Date d\'échéance' => date("d-m-Y", strtotime($row->due_date)),
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }

        return $data;
    }

    public function mout()
    {
        $this->year = (new GetSelectedYear())->run();
    }


    public function columns(): array
    {
        return [
            Column::make('Date de Transaction')
                ->format(function ($value, $column, $row) {
                    return  date("d-m-Y H:i:s", strtotime($row->purchase->created_at));
                }),

            Column::make('Réference', 'farmer_id')
                ->format(function ($value, $column, $row) {
                    return $row->purchase->reference;
                })
                ->sortable()
                ->addClass('ar'),
            Column::make('producteur', 'farmer_id')
                ->format(function ($value, $column, $row) {
                    return view('backend.depot-vente.fullname', compact('row'));
                })
                ->sortable()
                ->addClass('ap'),

            Column::make('Montant à régler (FCFA)', 'purchase_id')
                ->format(function ($value, $column, $row) {
                    $data = format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));

                    return view('backend.actions.html', compact('data'));
                })->addClass('am'),
            Column::make('Statut du paiement', 'purchase_id')
                ->format(function ($value, $column, $row) {
                    if ($row->status == "1") {
                        $data = "Paiement effectué";
                    } else {
                        $data = "Paiement non effectué";
                    }

                    return view('backend.actions.html', compact('data'));
                })
                ->addClass('as'),
            Column::make('Quantité achetée (Kg)')
                ->format(function ($value, $column, $row) {
                    $data =  $row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0);
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Date d\'echeance', 'date_due')
                ->format(function ($value, $column, $row) {
                    return view('backend.depot-vente.due_date', compact('row'));
                })
                ->addClass('ad')
                ->sortable(),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {

                    $nameOne = "";
                    $nameTwo = "";
                    $linkOne = "";
                    $linkTwo = "";

                    $nameOne = "Payer";
                    $nameTwo = "Consulter";
                    $purchaseId = $row->purchase->id;
                    $linkTwo = route('backend.purchases.show', $purchaseId);
                    return view('backend.depot-vente.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'linkOne', 'row'));
                })->addClass('aa')
        ];
    }


    public function paiementDepotVente()
    {
        //dump('bonjour');
        $this->emit('payerClick');
    }

    // public function query():Builder {
    //     //Log::info("inside query");
    //     return Depotvente::query()
    //     ->join('farmers','farmers.id','=','depotventes.farmer_id')
    //     ->select('farmers.lastname','farmers.firstname','farmers.phone','farmers.civility','depotventes.*')
    //     ->whereHas('purchase', function($query){
    //         $query->where('year_id','=',session()->get('year_purchase_id'));
    //     })
    //     ->where('depotventes.agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
    //     ->orderBy('depotventes.created_at','desc')
    //     ->when($this->getFilter('search'), function ($query, $search) {
    //         $query->orWhere('farmers.civility', 'like', '%'.$search.'%');
    //         $query->orWhere('farmers.lastname', 'like', '%'.$search.'%');
    //         $query->orWhere('farmers.firstname', 'like', '%'.$search.'%');
    //         $query->orWhere('farmers.phone', 'like', '%'.$search.'%');
    //     });
    // }

    public function query(): Builder
    {

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::where('speculation_name', 'Cacao')->get()->first()->id;
        }

        if ($speculation_id !== 'tout') {
            $year_id = Year::where('speculation_id', $speculation_id)->get()->pluck('id')->toArray();

            return Depotvente::query()
                ->latest('created_at')
                ->where('status', 0)
                ->with('farmer', 'agribusiness', 'purchase')
                ->where('agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
                ->whereHas('purchase', function ($query) use ($year_id) {
                    $query->whereIn('year_id', $year_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('farmer', function ($query) use ($search) {
                        $query->where('lastname', 'like', '%' . $search . '%');
                        $query->orWhere('firstname', 'like', '%' . $search . '%');
                        $query->orWhere('phone', 'like', '%' . $search . '%');
                        $query->orWhere('civility', 'like', '%' . $search . '%');
                    });
                    $query->orWhereHas('purchase', function ($query) use ($search) {
                        $query->where('reference', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        } else {
            $years = Year::where('state', 1)->get()->pluck('id')->toArray();

            return Depotvente::query()
                ->latest('created_at')
                ->where('status', 0)
                ->with('farmer', 'agribusiness', 'purchase')
                ->where('agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
                ->whereHas('purchase', function ($query) use ($years) {
                    //$query->whereIn('year_id',$years);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('farmer', function ($query) use ($search) {
                        $query->where('lastname', 'like', '%' . $search . '%');
                        $query->orWhere('firstname', 'like', '%' . $search . '%');
                        $query->orWhere('phone', 'like', '%' . $search . '%');
                        $query->orWhere('civility', 'like', '%' . $search . '%');
                    });
                    $query->orWhereHas('purchase', function ($query) use ($search) {
                        $query->where('reference', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    }
}
