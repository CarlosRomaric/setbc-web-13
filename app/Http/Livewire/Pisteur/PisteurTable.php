<?php

namespace App\Http\Livewire\Pisteur;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PisteurTable extends DataTableComponent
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

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $data = [];
        if($this->query()->get()->count()){
            return Excel::download(new ExportExcel($data), 'document-pisteur-'.date('d-m-Y-H-m').'.xlsx');
        }
       
    }

    public function getDataForExcel(){
        $data = [];
        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION") {
        foreach ($this->query()->get() as $row) {
            # code...
            $qteAchete=$row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
            }, 0);
            
            $qteLivre =  $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                        return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                            return $total + $purchase_item->weight;
                        }, 0));
                    }, 0));
            }, 0);

            $data[]=[
                'Nom & Prénoms'=>($row->buyer->type).':'.$row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname,
                'Contact'=>$row->phone,
                'Quantité achetée (Kg)'=>$qteAchete,
                'Qte livrée (Kg)'=>$qteLivre
            ];
       
            }
        }else{
            foreach ($this->query()->get() as $row) {
                # code...
                $qteAchete=$row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                }, 0);
                
                $qteLivre =  $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                            return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                return $total + $purchase_item->weight;
                            }, 0));
                        }, 0));
                }, 0);

                $token = $row->getToken();
        			//var_dump($token);
        			if($token==false)
            			$solde = 'Solde indisponible';

                	$object_solde = $row->getSoldeByUser($token);

                	if(isset($object_solde->object) && count($object_solde->object)>0){
	    				$solde = $object_solde->object[0]->balance;
                    }else{
                    	$solde = 0;
                    }

                $data[]=[
                    'Nom & Prénoms'=>($row->buyer->type).':'.$row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname,
                    'Contact'=>$row->phone,
                    'solde'=>$solde,
                    'Quantité achetée (Kg)'=>$qteAchete,
                    'Qte livrée (Kg)'=>$qteLivre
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
    	if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION") {
        	return [
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Contact', 'phone')
                ->sortable(),
                Column::make('Qte achetée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                        }, 0);
                }),
                Column::make('Qte livrée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                                    return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                        return $total + $purchase_item->weight;
                                    }, 0));
                                }, 0));
                        }, 0);
                    }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "Détails";
                    $linkTwo = route('backend.purchases.user', ['user' => $row]);
                    $nameThree = "";
                    $linkThree = "";

                	if (auth()->user()->type == "CONSEIL") {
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
        } else {

        return [
            // Column::make('Matricule', 'reference')
            //     ->sortable(),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Contact', 'phone')
                ->sortable(),
            Column::make('Solde')
                ->format(function ($value, $column, $row) {

        			$token = $row->getToken();
        			//var_dump($token);
        			if($token==false)
            			return 'Solde indisponible';

                	$object_solde = $row->getSoldeByUser($token);

                	if(isset($object_solde->object) && count($object_solde->object)>0)
	    				return $object_solde->object[0]->balance;
               		else
                    	return 0;
                }),
                Column::make('Qte achetée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                        }, 0);
                }),
                Column::make('Qte livrée (Kg)')
                    ->format(function ($value, $column, $row) {
                        return $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($total, $purchase_item) {
                                    return $total + ($purchase_item->verifiedPurchaseItem()->where('status','CORRECT')->get()->reduce(function ($total, $item) use ($purchase_item) {
                                        return $total + $purchase_item->weight;
                                    }, 0));
                                }, 0));
                        }, 0);
                    }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "Détails";
                    $linkTwo = route('backend.purchases.user', ['user' => $row]);
                    $nameThree = "";
                    $nameFor = "Recharger";
                    $linkFor = 'delegue.recharger-delegue';
                    $linkThree = "";
                    if (Gate::check('DELEGUE EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.delegue.actions', compact('nameOne','nameTwo','linkTwo','nameFor','linkFor', 'row'));
                    }
                    return null;
                })
        	];
        }
    }

    public function query(): Builder
    {
        return User::query()
            ->retrievingByType()
            //->orderBy('lastname')
            //->orderBy('firstname')
            ->orderByDesc('created_at')
            ->where('type', '=', 'PISTEUR')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('username', 'like', '%'.$search.'%');
            });
    }
}
