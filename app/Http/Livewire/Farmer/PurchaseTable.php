<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Year;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;

    public $farmer;
    public $advancedFilters = [];

    public bool $showSearch = false;

    protected $listeners = [
        'refreshList'          => 'query',
        'triggerExport'        => 'exportSelected',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetPurchaseTable'   => 'resetTable',
    ];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    protected string $tableName = 'purchases';

    public function mount(Farmer $farmer)
    {
        $this->farmer = $farmer;
    }

    public function exportSelected()
    {
        //$data = $this->getDataForExcel();
        //return Excel::download(new ExportExcel($data), 'document-historique-des-achats-'.$this->farmer->lastname.'-'.$this->farmer->firstname.'-'.date('d-m-Y-H-m').'.xlsx');

        $queryPurchase = [
            'farmer_id' => $this->farmer->id,
            'user_id' => auth()->user()->id,
        ];



        $queryPurchase['agribusiness_id'] = auth()->user()->agribusiness_id;

        $this->emit('openModal', 'farmer.purchase-excel', ['queryPurchase' => $queryPurchase]);
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {
            if ($row->status == 'PAYE') {
                $status = 'PAIEMENT EFFECTUÉ';
            } else {
                $status = 'PAIEMENT EN ATTENTE';
            }
            $data[] = [
                'Ref/Date' => $row->reference . ' / ' . date_format_fr($row->created_at),
                'Quantité achetée (Kg)' => $row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Type d\'achat/statut' => $row->origin . ' - ' . $status,
                'Montant (FCFA)' => format_amount($row->purchaseItems->reduce(function ($total, $item) {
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
            Column::make('Date de paiement')
                ->format(function ($value, $column, $row) {
                    return $row->created_at ? date('d-m-Y', strtotime($row->created_at)) : 'N/A';
                }),
            Column::make('Quantité achetée', 'id')
                ->format(function ($value, $column, $row) {
                    return $row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0);
                }),
            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));
                }),
            Column::make('Montant reglé en PUSH / ESPECES (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.amount', compact('row'));
                }),
            Column::make('Delegue ou pisteur', 'id')
                ->format(function ($value, $column, $row) {
                    return $row->user ? $row->user->lastname . " " . $row->user->firstname : "";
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
                        $nameTwo = "Détail";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    public int $perPage = 25;
    public array $perPageAccepted = [10, 25, 50, 100];

    protected array $computableProperties = ['search'];

    public function applyAdvancedFilters($filters): void
    {
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        $this->fill(['search' => '']);
    }

    public function resetTable(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        $this->fill(['search' => '']);
    }

    public function query(): Builder
    {
        $query = Purchase::query()
            ->where('farmer_id', '=', $this->farmer->id)
            ->whereHas('year', function ($q) {
                $q->where('state', '=', 1);
            })
            ->select('purchases.*')
            ->with([
                'user:id,firstname,lastname,phone,email,username',
                'farmer:id,firstname,lastname,phone,identifier,residence,delegation',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
            ])
            ->orderByDesc('created_at');

        $this->applySearchFilters($query);

        return $query;
    }

    private function applySearchFilters($query): void
    {
        $search = $this->getFilter('search');

        if ($search) {
            $phoneSearch = preg_replace('/[^0-9]/', '', $search);

            $query->where(function ($q) use ($search, $phoneSearch) {
                $q->where('purchases.reference', 'like', '%' . $search . '%')
                    ->orWhere('purchases.type', 'like', '%' . $search . '%')
                    ->orWhere('purchases.origin', 'like', '%' . $search . '%')
                    ->orWhere('purchases.status', 'like', '%' . $search . '%')
                    ->orWhere('purchases.certifications', 'like', '%' . $search . '%')
                    ->orWhereHas('purchaseItems', function ($q) use ($search) {
                        $q->where('purchase_items.code', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('farmer', function ($q) use ($search, $phoneSearch) {
                        $q->where(function ($subQ) use ($search, $phoneSearch) {
                            $subQ->where('farmers.identifier', 'like', '%' . $search . '%')
                                ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                                ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw('farmers.phone LIKE ?', [$phoneSearch . '%'])
                                ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                                ->orWhere('farmers.delegation', 'like', '%' . $search . '%');
                        });
                    })
                    ->orWhereHas('user', function ($q) use ($search, $phoneSearch) {
                        $q->where(function ($subQ) use ($search, $phoneSearch) {
                            $subQ->where('users.lastname', 'like', '%' . $search . '%')
                                ->orWhere('users.firstname', 'like', '%' . $search . '%')
                                ->orWhereRaw('users.phone LIKE ?', [$phoneSearch . '%'])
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

        if (!empty($this->advancedFilters)) {
            foreach ($this->advancedFilters as $filter => $value) {
                if (empty($value)) continue;

                switch ($filter) {
                    case 'reference':
                        $query->where('purchases.reference', 'like', '%' . $value . '%');
                        break;
                    case 'type_achat':
                        if ($value === 'TOUT') break;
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
                            if (!empty($value['start'])) {
                                $query->whereDate('purchases.created_at', '>=', $value['start']);
                            }
                            if (!empty($value['end'])) {
                                $query->whereDate('purchases.created_at', '<=', $value['end']);
                            }
                        }
                        break;
                    case 'delegue_nom':
                        $query->whereHas('user', fn($q) => $q->where('users.lastname', 'like', '%' . $value . '%'));
                        break;
                    case 'delegue_prenom':
                        $query->whereHas('user', fn($q) => $q->where('users.firstname', 'like', '%' . $value . '%'));
                        break;
                    case 'delegue_telephone':
                        $phone = preg_replace('/[^0-9]/', '', $value);
                        $query->whereHas('user', fn($q) => $q->whereRaw('users.phone LIKE ?', [$phone . '%']));
                        break;
                }
            }
        }
    }
}
