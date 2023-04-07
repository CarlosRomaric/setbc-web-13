<?php

namespace App\Http\Livewire\Storage;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\VerifiedPurchaseItem;
use App\Models\Year;
use App\Models\Speculation;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class verifiedPurchaseItemTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
        'description' => 'Description',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'storages';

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
            Column::make('Producteur')
                ->format(function ($value, $column, $row) {
                    return $row->verifiedPurchase->purchase->farmer->lastname.' '.$row->verifiedPurchase->purchase->farmer->firstname;
                }),
            Column::make('Magasinier','purchaseItem.weight')
                ->format(function ($value, $column, $row) {
                    return $row->verifiedPurchase->user->lastname.' '.$row->verifiedPurchase->user->firstname;
                }),
            Column::make('Délégué/Acheteur','purchaseItem.weight')
                ->format(function ($value, $column, $row) {
                    return $row->verifiedPurchase->purchase->user->lastname.' '.$row->verifiedPurchase->purchase->user->firstname;
                }),
            Column::make('Quantité Receptionée','purchaseItem.weight')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->purchaseItem->weight);
                })
                ->sortable(),
            Column::make('Prix','purchaseItem.amount')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->purchaseItem->amount);
                })
                ->sortable(),
            Column::make('Date de réception')
                ->format(function ($value, $column, $row) {
                    return date('d/m/Y H:i:s',strtotime($row->created_at));
                }),
        ];
    }

    public function query(): Builder
    {
        $this->storage_id =session()->get('storage_id');


        return VerifiedPurchaseItem::query()
            ->with(['purchaseItem','verifiedPurchase'])
            ->latest('created_at')
            ->whereHas('verifiedPurchase', function ($query) {
                $query->where('storage_id', '=', $this->storage_id );
            })
            ->whereHas('purchaseItem', function ($query) {
            
            	if(!is_null(session()->get('year_id'))){
                
            		$query->whereHas('purchase', function ($query) {
            			// $query->where('year_id', '=', session()->get('year_id') );
            			$query->whereHas('year', function ($query) {
                       		$query->whereHas('speculation', function ($query) {
                            
	    	    				$year = Year::find(session()->get('year_id'));
	    	    				$speculation = Speculation::find($year->speculation_id);
                
            					$query->where('speculation_name', '=',$speculation->speculation_name);
            				});
            			});
            		});
            	}
            
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('code', 'like', '%'.$search.'%');
            });
    }
}
