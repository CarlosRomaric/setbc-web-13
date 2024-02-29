<?php

namespace App\Http\Livewire\Delegue;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Year;
use App\Models\Speculation;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Config;
use Log;

class DelegueTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    public $year;

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-liste-des-délégués-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
            
            if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){
                $data[]=[
                    'Matricule'=>$row->reference,
                    'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                    'Contact'=>$row->phone,
                    'Coopérative'=>$row->agribusiness->sigle,
                    'Qte achetée (Kg)'=> $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                                    return $t + $item->weight;
                                                }, 0));
                                        }, 0),
                    'Qte livrée (Kg)'=>$row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                        return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                                                return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                                    return $total + $purchase_item->weight;
                                                }, 0));
                                            }, 0));
                                    }, 0),
                    
                   ];
            }else{
                    $token = $row->getToken();
                    $solde = '';
        			if($token==false){
                        $solde =  'Solde indisponible';
                    }
                	$object_solde = $row->getSoldeByUser($token);
                
                	if(isset($object_solde->object) && count($object_solde->object)>0){
                        $solde=format_amount($object_solde->object[0]->balance).' FCFA';
                    }else{
                        $solde='0';
                    }
                    	
                
                $data[]=[
                    'Matricule'=>$row->reference,
                    'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                    'Contact'=>$row->phone,
                    'Coopérative'=>$row->agribusiness->sigle,
                    'solde (FCFA)'=>$solde,
                    'Qte achetée (Kg)'=> $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                                    return $t + $item->weight;
                                                }, 0));
                                        }, 0),
                    'Qte livrée (Kg)'=>$row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                        return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                                                return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                                    return $total + $purchase_item->weight;
                                                }, 0));
                                            }, 0));
                                    }, 0),
                    
                   ];
            }
           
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
    	if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){
        	return [
            Column::make('Matricule', 'reference')
                ->sortable(),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Contacts', 'phone')
            ->format(function($value, $column, $row){
                return view('backend.user.phone-splitter', compact('row'));
            }),
            Column::make('Coopérative',)
            ->format(function($value, $column, $row){
               
                return !is_null($row->agribusiness)? $row->agribusiness->sigle:'';
            })
            ->sortable(),
            
            Column::make('Qte achetée (Kg)')
                ->format(function ($value, $column, $row) {
                
                    return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                    }, 0);

            }),
          
            // Column::make('Qte livrée (Kg)')
            //     ->format(function ($value, $column, $row) {
					
			    	
            //         return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
            //             return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
            //                     return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
            //                         return $total + $purchase_item->weight;
            //                     }, 0));
            //                 }, 0));
            //         }, 0);

                    
            //     }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "Détails";
                    $linkTwo = route('backend.purchases.user', ['user' => $row]);
                    $nameThree = "";
                    $linkThree = "";
                
                	if(auth()->user()->type="CONSEIL"){
	                    $nameThree = $row->is_active ==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                     	$linkThree = route('backend.users.status', ['user' => $value]);
                    }
                	
                    if (Gate::check('DELEGUE EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.delegue.actions', compact('nameOne','nameTwo','linkTwo','nameThree','linkThree', 'row'));
                    }
                    return null;
                })
        	];
        }else{
        
        return [
            Column::make('Matricule', 'reference')
            ->format(function($value, $column, $row){
                    if(!$row->is_active){
                        $data = '<b class="text-red-500">'.$value.'</b>';
                    }else{
                        $data = "<b>$value</b>";
                    }
                   
                	return view('backend.actions.html', compact('data'));
            })
            ->sortable(),
            Column::make('Nom et prenoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Contacts', 'phone')
            ->format(function($value, $column, $row){
                return view('backend.user.phone-splitter', compact('row'));
            }),
            // Column::make('Coopérative')
            // ->format(function($value, $column, $row){
            //     return $row->agribusiness->sigle;
            // })
            // ->sortable(),
            Column::make('Solde Actuel (FCFA)')
                ->format(function ($value, $column, $row) {
                    if(!$row->is_active){
                        $token = $row->getToken();
                        $data='';
                        if($token==false){
                            $data = '<b class="text-red-500">Solde indisponible</b>';
                        }
                            
                        $object_solde = $row->getSoldeByUser($token);
                    
                        if(isset($object_solde->object) && count($object_solde->object)>0){
                            $data = '<b class="text-red-500 ">'.format_amount($object_solde->object[0]->balance).'</b>';
                        }else{
                            $data = '<b class="text-red-500">0</b>';
                        }
                    }else{
                        $token = $row->getToken();
                        if($token==false){
                            $data = 'Solde indisponible';
                        }
                           
                        
                    
                        $object_solde = $row->getSoldeByUser($token);
                    
                        if(isset($object_solde->object) && count($object_solde->object)>0){
                            $data = format_amount($object_solde->object[0]->balance);
                        }else{
                            $data = 0;
                        }
                    }

                    return view('backend.actions.html', compact('data'));
                
                }),
                
                Column::make('Qte achetée (Kg)')
                    ->format(function ($value, $column, $row) {
                    
                        $qte = $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                        }, 0);
                        if(!$row->is_active){
                            $data = '<b class="text-red-500">'.$qte.'</b>';
                        }else{
                            $data = $qte;
                        }

                        return view('backend.actions.html', compact('data'));
                }),
                // Column::make('Qte livrée (Kg)')
                //     ->format(function ($value, $column, $row) {
                        
                        
                //         return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                //             return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                //                     return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                //                         return $total + $purchase_item->weight;
                //                     }, 0));
                //                 }, 0));
                //         }, 0);
    
                        
                //     }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "Détails";
                    $linkTwo = route('backend.purchases.user', ['user' => $row]);
                    $nameThree = "";
                    $nameFor = "Recharger";
                    $nameFive = "Debiter";
                    $linkFor = 'delegue.recharger-delegue';
                    $linkFive = 'delegue.debiter-delegue';
                    $linkThree = "";
                    if (Gate::check('DELEGUE EDITION')) {
                        $nameThree = $row->is_active ==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                        $linkThree = route('backend.users.status', ['user' => $value]);
                        $nameOne = "Modifier";
                        return view('backend.delegue.actions', compact('nameOne','nameTwo','linkTwo', 'nameThree','linkThree','nameFor','nameFive','linkFor','linkFive', 'row'));
                    }
                    return null;
                })
        	];
        
        }
    }

    public function query(): Builder
    {

        Log::info("inside query");
    
        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
                
    	if(auth()->user()->type=="DELEGATION" || auth()->user()->type=="CONSEIL" || auth()->user()->type="AUTRES"){
        
    		// return User::query()
            // 	->where('type', '=', 'DELEGUE')
            // 	->with('agribusiness')
           	// 	// ->whereHas('agribusiness', function ($query) {
            //     // 	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            // 	// })
            //     ->orderByDesc('created_at')
            // 	->when($this->getFilter('search'), function ($query, $search) {
            //     	$query->where('reference', 'like', '%'.$search.'%');
            //     	$query->orWhere('lastname', 'like', '%'.$search.'%');
            //     	$query->orWhere('firstname', 'like', '%'.$search.'%');
            //     	$query->orWhere('email', 'like', '%'.$search.'%');
            //     	$query->orWhereHas('agribusiness', function($query) use ($search){
            //             $query->where('sigle','like','%'.$search.'%');
            //         });
            //     	$query->orWhere('phone', 'like', '%'.$search.'%');
            //     	$query->orWhere('username', 'like', '%'.$search.'%');
            // 	});
            return User::query()
                ->where('type', '=', 'DELEGUE')  // Ajout de cette condition pour filtrer par type
                ->with('agribusiness')
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('type', '=', 'DELEGUE');  // Ajout de cette condition pour filtrer par type
                        $subquery->where('reference', 'like', '%' . $search . '%');
                        $subquery->orWhere('lastname', 'like', '%' . $search . '%');
                        $subquery->orWhere('firstname', 'like', '%' . $search . '%');
                        $subquery->orWhere('email', 'like', '%' . $search . '%');
                        $subquery->orWhereHas('agribusiness', function ($query) use ($search) {
                            $query->where('sigle', 'like', '%' . $search . '%');
                        });
                        $subquery->orWhere('phone', 'like', '%' . $search . '%');
                        $subquery->orWhere('username', 'like', '%' . $search . '%');
                    });
            });
        
        }

        if(auth()->user()->type=="COOPERATIVE" || auth()->user()->type=="COOPERATIVE-SUPERVISEUR"){
            return User::query()
            ->where('type', '=', 'DELEGUE')
            	->with('agribusiness')
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
           		// ->whereHas('agribusiness', function ($query) {
                // 	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	// })
                ->orderByDesc('created_at')
            	->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('type', '=', 'DELEGUE'); 
                        $subquery->where('reference', 'like', '%'.$search.'%');
                        $subquery->orWhere('lastname', 'like', '%'.$search.'%');
                        $subquery->orWhere('firstname', 'like', '%'.$search.'%');
                        $subquery->orWhere('email', 'like', '%'.$search.'%');
                        $subquery->orWhereHas('agribusiness', function($query) use ($search){
                            $query->where('sigle','like','%'.$search.'%');
                        });
                        $subquery->orWhere('phone', 'like', '%'.$search.'%');
                        $subquery->orWhere('username', 'like', '%'.$search.'%');
                    });
                	
            	});
        }
        
        Log::info("getting all deleguate");
        return User::query()
            ->retrievingByType()
            ->orderByDesc('created_at')
            ->where('type', '=', 'DELEGUE')
            ->orderByDesc('created_at')
            ->with('agribusiness')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('username', 'like', '%'.$search.'%');
                $query->orWhereHas('agribusiness', function($query) use ($search){
                    $query->where('sigle','like','%'.$search.'%');
                });
            });
    }

    // public function filters(): array
    // {
    //     return [
    //     ];
    // }
}
