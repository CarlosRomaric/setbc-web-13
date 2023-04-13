<?php

namespace App\Http\Livewire\Storage;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Storage;
<<<<<<< HEAD
use App\Models\Year;
use App\Models\Purchase;
=======
>>>>>>> 2fa7fcf (initial commit)
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class StorageTable extends DataTableComponent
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
            Column::make('Magasin', 'name')
                ->format(function ($value, $column, $row) {
                    return view('backend.storage.name', compact('row'));
                })
                ->sortable(),
            Column::make('Cooperative/Acheteur')
                ->format(function ($value, $column, $row) {
                	return view('backend.storage.agri-buyer', compact('row'));
                }),
            Column::make('Qté Receptionée Café (Kg)','id')
                ->format(function ($value, $column, $row) {

<<<<<<< HEAD
                    return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                        return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café' && $year->state==1)
                                    return $t + $Verified_purchase_item->purchaseItem->weight;
                            }, 0));
                    }, 0);

=======
                    return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM years,purchases,verified_purchases,purchase_items,verified_purchase_items,speculations WHERE purchase_items.purchase_id = purchases.id
                            AND verified_purchases.purchase_id=purchases.id AND years.id=purchases.year_id AND years.state=1 AND speculations.id=years.speculation_id AND speculation_name='Café' AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchases.storage_id='$row->id '
                    ")[0]->total_weight+0);
>>>>>>> 2fa7fcf (initial commit)
                }),
            Column::make('Qté Receptionée Cacao (Kg)','id')
                ->format(function ($value, $column, $row) {

<<<<<<< HEAD
                    return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                        return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao' && $year->state==1)
                                    return $t + $Verified_purchase_item->purchaseItem->weight;
                            }, 0));
                    }, 0);
=======
                    return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM years,purchases,verified_purchases,purchase_items,verified_purchase_items,speculations WHERE purchase_items.purchase_id = purchases.id
                            AND verified_purchases.purchase_id=purchases.id AND years.id=purchases.year_id AND years.state=1 AND speculations.id=years.speculation_id AND speculation_name='Cacao' AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchases.storage_id='$row->id '
                    ")[0]->total_weight+0);
>>>>>>> 2fa7fcf (initial commit)
                }),
            Column::make('Qté en stock Café (Kg)')
                ->format(function ($value, $column, $row) {

<<<<<<< HEAD
                    return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                        return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café')
                                    return $t + $Verified_purchase_item->purchaseItem->weight;
                            }, 0));
                    }, 0);
=======
                    return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchases,verified_purchases,purchase_items,verified_purchase_items,speculations,years WHERE purchase_items.purchase_id = purchases.id
                            AND verified_purchases.purchase_id=purchases.id  AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id AND years.id=purchases.year_id
                            AND speculations.id=years.speculation_id AND speculation_name='Café'
                            AND verified_purchases.storage_id='$row->id '
                    ")[0]->total_weight+0);
>>>>>>> 2fa7fcf (initial commit)
                }),
            Column::make('Qté en stock Cacao (Kg)')
                ->format(function ($value, $column, $row) {

<<<<<<< HEAD
                    return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                        return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao')
                                    return $t + $Verified_purchase_item->purchaseItem->weight;
                            }, 0));
                    }, 0);

=======
                    return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchases,verified_purchases,purchase_items,verified_purchase_items,speculations,years WHERE purchase_items.purchase_id = purchases.id
                            AND verified_purchases.purchase_id=purchases.id  AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id AND years.id=purchases.year_id 
                            AND speculations.id=years.speculation_id AND speculation_name='Cacao'
                            AND verified_purchases.storage_id='$row->id '
                    ")[0]->total_weight+0);
>>>>>>> 2fa7fcf (initial commit)
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('MAGASIN EDITION')) {
                        
                        if (Gate::check('MAGASIN LISTE')) {
                            $nameTwo = "Détails";
                            $linkTwo = route('backend.storage.show', ['storage' => $row->id]);;
                        }

                        $nameOne = "Modifier";
                        return view('backend.storage.actions', compact('nameOne','nameTwo','linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
    
    	if(auth()->user()->type=="DELEGATION"){
        
    		return Storage::query()
            	->with('agribusiness')
           		->whereHas('agribusiness', function ($query) {
                	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	})
            	->when($this->getFilter('search'), function ($query, $search) {
                	$query->where('name', 'like', '%'.$search.'%');
                	$query->orWhere('description', 'like', '%'.$search.'%');
                	$query->orWhereHas('agribusiness', function ($query) use ($search) {
                    	$query->where('name', 'like', '%'.$search.'%');
                    	$query->orWhere('sigle', 'like', '%'.$search.'%');
                    	$query->orWhere('address', 'like', '%'.$search.'%');
                    	$query->orWhere('address', 'like', '%'.$search.'%');
                   		$query->orWhere('created_year', 'like', '%'.$search.'%');
                	});
                	$query->orWhereHas('buyer', function ($query) use ($search) {
                    	$query->where('name', 'like', '%'.$search.'%');
                    	$query->orWhere('lastname', 'like', '%'.$search.'%');
                    	$query->orWhere('firstname', 'like', '%'.$search.'%');
                    	$query->orWhere('phone', 'like', '%'.$search.'%');
                    	$query->orWhere('address', 'like', '%'.$search.'%');
                    	$query->orWhere('created_year', 'like', '%'.$search.'%');
                    	$query->orWhere('type', 'like', '%'.$search.'%');
                	});
            	});
        
        }
    
        return Storage::query()
            //->latest('created_at')
            ->retrievingForAgribusinessAndBuyer()
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('name', 'like', '%'.$search.'%');
                $query->orWhere('description', 'like', '%'.$search.'%');
                $query->orWhereHas('agribusiness', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('sigle', 'like', '%'.$search.'%');
                    $query->orWhere('address', 'like', '%'.$search.'%');
                    $query->orWhere('address', 'like', '%'.$search.'%');
                    $query->orWhere('created_year', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('buyer', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('address', 'like', '%'.$search.'%');
                    $query->orWhere('created_year', 'like', '%'.$search.'%');
                    $query->orWhere('type', 'like', '%'.$search.'%');
                });
            });
    }
}
