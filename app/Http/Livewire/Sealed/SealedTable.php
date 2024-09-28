<?php

namespace App\Http\Livewire\Sealed;

use App\Models\Year;
use App\Models\Sealed;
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
        //'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'sealeds';

    public function exportSelected()
    {
        $data = $this->getDataForExcel()
;        return Excel::download(new ExportExcel($data), 'document-liste-des-scellés-'.date('d-m-Y-H-m').'.xlsx');
    }

    public  function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
           $data[]=[
                'Code'=>$row->code,
                'Délégué'=>$row->purchaseItem->purchase->user->lastname.' '.$row->purchaseItem->purchase->user->firstname,
                'Producteur'=>$row->purchaseItem->purchase->farmer->lastname.' '.$row->purchaseItem->purchase->farmer->firstname,
                'Date du scanne'=> date_format_fr($row->updated_at),
           ];
        }
        return $data;
    }

    public function filters():array 
    {
        return [
            'start_date'=>Filter::make('Date de début')
                                ->date([
                                    
                                ]),
            'end_date'=>Filter::make('Date de fin')
                              ->date([
                                
                            ])
        ];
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
            Column::make('Delegue')
                ->format(function ($value, $column, $row) {
                   
                    if(isset($row->purchaseItem->first()->purchase->user->lastname) && ($row->statut="USED")){
                        //dump($row->purchaseItem->purchase->user->agribusiness());
                        return $row->purchaseItem->first()->purchase->user->lastname.' '.$row->purchaseItem->first()->purchase->user->firstname;
                    }
                   

                }),
            Column::make('Producteur')
                ->format(function ($value, $column, $row) {
                   
                    if(isset($row->purchaseItem->first()->purchase->farmer->lastname) && ($row->statut="USED")){
                       
                        return $row->purchaseItem->first()->purchase->farmer->lastname.' '.$row->purchaseItem->first()->purchase->farmer->firstname;
                    }
                   
                }),
            
            Column::make('Date d\'utilisation')
                ->format(function ($value, $column, $row) {
                    if($row->statut=='USED'){
                        return date_format_fr($row->updated_at);
                    }
                   
                })
            ->sortable(),
            Column::make('Statut')
                ->format(function ($value, $column, $row) {
                    if($row->statut=='USED'){
                        return 'utilisé';
                    }else{
                        return 'Non utilisé';
                    }
                    
                })
            ->sortable()
        ];
    }

    public function query(): Builder
    {
        $this->lot_id = session()->get('lot_id');
       
            return Sealed::query()
            ->with(['lot','purchaseItem'])
            ->whereHas('lot', function ($query) {
                $query->where('lot_id', '=', $this->lot_id );
                //$query->where('statut', '=', 'USED');
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->whereHas('lot', function ($query) use ($search) {
                    $query->where('num', 'like', '%'.$search.'%');
                    $query->where('code', 'like', '%'.$search.'%');
                });
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });

    }
}
