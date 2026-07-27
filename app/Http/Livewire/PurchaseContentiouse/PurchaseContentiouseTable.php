<?php

namespace App\Http\Livewire\PurchaseContentiouse;

use App\Models\Year;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Support\Facades\DB;
use App\Models\PurchaseContentious;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PurchaseContentiouseTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'purchases';

    public function exportSelected()
    {
        $queryPurchaseContentiouse = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];
        
        $this->emit('openModal', 'purchase-contentiouse.purchase-contentiouse-excel',['queryPurchaseContentiouse'=>$queryPurchaseContentiouse]);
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

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    public function columns(): array
    {
        return [
            Column::make('Scellé', 'code')
                ->sortable(),
            Column::make("Date d'achat", 'created_at')
                ->format(function ($value, $column, $row) {
                    return date('d-m-Y H:i:s', strtotime($row->created_at));
                })
                ->sortable(),
            Column::make("Quantité")
                ->format(function ($value, $column, $row) {
                    PurchaseItem::where('code', '=', $row->code)->first()->weight;
                })
                ->sortable(),
            Column::make("Délégué",)
                ->format(function ($value, $column, $row) {
                    return $row->user->lastname . ' ' . $row->user->firstname;
                })
                ->sortable(),
            Column::make('Mode de paiement', 'code')
                ->format(function ($value, $column, $row) {
                    // Une ligne litigieuse est un scellé (code), pas un achat : on
                    // remonte à l'achat via le scellé pour connaître son mode de
                    // paiement. Même détour que les colonnes Quantité et Actions
                    // ci-dessus.
                    $item = PurchaseItem::where('code', '=', $row->code)->first();
                    $purchase = $item ? Purchase::find($item->purchase_id) : null;
                    if (is_null($purchase)) {
                        return '';
                    }

                    return view('backend.purchase.payment-method', ['row' => $purchase]);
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
                        $linkTwo = route('backend.purchases.show', ['purchase' => PurchaseItem::where('code', '=', $row->code)->first()->purchase_id]);
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {


        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            return PurchaseContentious::query()
                ->latest('created_at')
                ->with('user')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('code', 'like', '%' . $search . '%');
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }


        return PurchaseContentious::query()
            ->latest('created_at')
            ->with('user')
            ->whereHas('user', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('code', 'like', '%' . $search . '%');
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }
}
