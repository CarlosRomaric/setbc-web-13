<?php

namespace App\Http\Livewire\Storage;

use App\Models\Year;
use App\Models\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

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


    public function exportSelected()
    {
        //$queryStorage = $this->query()->get();
        $userId = auth()->user()->id;

        $this->emit('openModal', 'storage.storage-excel',['userId'=>$userId]);

        //$data = $this->getDataForExcel();
        //return Excel::download(new ExportExcel($data), 'document-liste-magasins'.date('d-m-Y-H-m').'.xlsx');
    }

    // public function getDataForExcel(){
    //     $data = [];
    //     foreach($this->query()->get() as $row) {

    //         if($row->agribusiness_id){
    //             $agribusiness = $row->agribusiness->delegation->delegation_name ?? ''.$row->agribusiness->city ?? '';
    //         }
        
    //       $buyer = ($row->buyer_id)?$row->buyer->address:'';

    //       $data[]=[
    //         'Magasin'=> $row->name.' '.$row->town,
    //         'Cooperative/Acheteur'=>$row->agribusiness->sigle ?? $row->buyer->name  ?? $row->buyer->firstname.' '.$row->buyer->lastname.'-'.$buyer.'-'.$agribusiness,
    //         'Qté Receptionée Café (Kg)' =>$row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
    //             return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

    //                     $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

    //                     if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café' && $year->state==1)
    //                         return $t + $Verified_purchase_item->purchaseItem->weight;
    //                 }, 0));
    //         }, 0),
    //         'Qté Receptionée Cacao (Kg)'=>$row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
    //             return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

    //                     $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

    //                     if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao' && $year->state==1)
    //                         return $t + $Verified_purchase_item->purchaseItem->weight;
    //                 }, 0));
    //         }, 0),
    //         'Qté en stock Café (Kg)'=> $row->CafeStock,
    //         'Qté en stock Cacao (Kg)'=> $row->CacaoStock

    //       ];
    //     }
    //     return $data;
    // }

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
        if(auth()->user()->type=='ADG'){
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
            /*     
                Column::make('Qté Receptionée Café (Kg)','id')
                    ->format(function ($value, $column, $row) {
                        return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                    $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                    if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café' && $year->state==1)
                                        return $t + $Verified_purchase_item->purchaseItem->weight;
                                }, 0));
                        }, 0);
                    }),
                Column::make('Qté Receptionée Cacao (Kg)','id')
                    ->format(function ($value, $column, $row) {
                        return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                    $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                    if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao' && $year->state==1)
                                        return $t + $Verified_purchase_item->purchaseItem->weight;
                                }, 0));
                        }, 0);
                    }),
                */
                Column::make('Qté en stock Café (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CafeStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Qté en stock Cacao (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CacaoStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                
            ];
        }else{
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
            /*     
                Column::make('Qté Receptionée Café (Kg)','id')
                    ->format(function ($value, $column, $row) {
                        return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                    $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                    if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café' && $year->state==1)
                                        return $t + $Verified_purchase_item->purchaseItem->weight;
                                }, 0));
                        }, 0);
                    }),
                Column::make('Qté Receptionée Cacao (Kg)','id')
                    ->format(function ($value, $column, $row) {
                        return  $row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                    $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                    if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao' && $year->state==1)
                                        return $t + $Verified_purchase_item->purchaseItem->weight;
                                }, 0));
                        }, 0);
                    }),
                */
                Column::make('Qté en stock Café (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CafeStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Qté en stock Cacao (Kg)')
                    ->format(function ($value, $column, $row) {
                        $data =  $row->CacaoStock;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Actions', 'id')
                    ->format(function($value, $column, $row) {
                        $nameTwo = "";
                        $linkTwo = "";
                        if (Gate::check('MAGASIN EDITION')) {

                            if (Gate::check('MAGASIN LISTE')) {
                                //$nameTwo = "Détails";
                                //$linkTwo = route('backend.storage.show', ['storage' => $row->id]);;
                            }

                            $nameOne = "Modifier";
                            return view('backend.storage.actions', compact('nameOne','nameTwo','linkTwo', 'row'));
                        }
                        return null;
                    })
            ];
        }

    }

    public function query(): Builder
    {
       
       
    	if (auth()->user()->type == "DELEGATION") {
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
            	})->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });;
        }

        if(auth()->user()->type == "COOPERATIVE" || auth()->user()->type=="COOPERATIVE-SUPERVISEUR" || auth()->user()->type=="ADG"){
            return Storage::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                        $subquery->where('name', 'like', '%'.$search.'%');
                        $subquery->orWhere('description', 'like', '%'.$search.'%');
                        $subquery->orWhereHas('agribusiness', function ($query) use ($search) {
                            $query->where('name', 'like', '%'.$search.'%');
                            $query->orWhere('sigle', 'like', '%'.$search.'%');
                            $query->orWhere('address', 'like', '%'.$search.'%');
                            $query->orWhere('address', 'like', '%'.$search.'%');
                            $query->orWhere('created_year', 'like', '%'.$search.'%');
                        });
                        $subquery->orWhereHas('buyer', function ($query) use ($search) {
                            $query->where('name', 'like', '%'.$search.'%');
                            $query->orWhere('lastname', 'like', '%'.$search.'%');
                            $query->orWhere('firstname', 'like', '%'.$search.'%');
                            $query->orWhere('phone', 'like', '%'.$search.'%');
                            $query->orWhere('address', 'like', '%'.$search.'%');
                            $query->orWhere('created_year', 'like', '%'.$search.'%');
                            $query->orWhere('type', 'like', '%'.$search.'%');
                        });
                    
                    });
                
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
       
        if(auth()->user()->type == "CONSEIL" || auth()->user()->type=="AUTRES")
        {
            return Storage::query()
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
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });

           
        }

        
    }
}
