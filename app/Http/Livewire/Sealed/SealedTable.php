<?php

namespace App\Http\Livewire\Sealed;

use App\Models\Sealed;
use App\Models\Year;
use App\Models\Agribusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class SealedTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];
    public $sealed;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public $lot_id = null;

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'sealeds';

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function mount()
    {
        $this->sealed = new Sealed();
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
            Column::make('Code', 'code')
                ->sortable(),
            Column::make('Délégué')
                ->format(function ($value, $column, $row) {

                    return $row->purchaseItem->purchase->user->lastname.' '.$row->purchaseItem->purchase->user->firstname;

                }),
            Column::make('Producteur')
                ->format(function ($value, $column, $row) {

                    return $row->purchaseItem->purchase->farmer->lastname.' '.$row->purchaseItem->purchase->farmer->firstname;
                }),
            Column::make('Date du scanne')
                ->format(function ($value, $column, $row) {

                    return $row->updated_at;
                })
            ->sortable()
        ];
    }

    public function query(): Builder
    {
        $this->lot_id =session()->get('lot_id');
    
        return Sealed::query()
            ->with(['lot','purchaseItem'])
            ->whereHas('lot', function ($query) {
                $query->where('lot_id', '=', $this->lot_id );
                $query->where('statut', '=', 'USED');
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->whereHas('lot', function ($query) use ($search) {
                    $query->where('num', 'like', '%'.$search.'%');
                    $query->where('code', 'like', '%'.$search.'%');
                });
            });

    }
}
