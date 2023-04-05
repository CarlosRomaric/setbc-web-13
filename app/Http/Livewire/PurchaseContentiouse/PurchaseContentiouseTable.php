<?php

namespace App\Http\Livewire\PurchaseContentiouse;

use App\Models\Purchase;
use App\Models\Year;
use App\Models\PurchaseContentious;
use App\Models\PurchaseItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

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
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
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
            Column::make('Scellé', 'code')
                ->sortable(),
            Column::make("Date d'achat", 'created_at')
                ->format(function ($value, $column, $row) {
                    return date_format_fr($row->created_at);
                })
                ->sortable(),
            Column::make("Quantité")
                ->format(function ($value, $column, $row) {
                	PurchaseItem::where('code','=',$row->code)->first()->weight;
                })
                ->sortable(),
            Column::make("Délégué", 'created_at')
                ->format(function ($value, $column, $row) {
                    return $row->user->lastname.' '.$row->user->firstname;
                })
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('ACHAT DETAIL')) {
                        $nameTwo = "Détail";
                        $linkTwo = route('backend.purchases.show', ['purchase' => PurchaseItem::where('code','=',$row->code)->first()->purchase_id]);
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
                 $query->where('code', 'like', '%'.$search.'%');
            });
        }

        
       return PurchaseContentious::query()
            ->latest('created_at')
            ->with('user')
            ->whereHas('user', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                 $query->where('code', 'like', '%'.$search.'%');
            });
    }
}
