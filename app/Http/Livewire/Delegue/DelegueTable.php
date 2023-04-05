<?php

namespace App\Http\Livewire\Delegue;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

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

    protected string $tableName = 'users';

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
    	if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION"){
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
            Column::make('Qte achetée (Kg)')
                ->format(function ($value, $column, $row) {
                    //return $row->quantityBuyed();
                
		    	if(is_null(session()->get('year_id'))){
                    return format_amount(DB::select("SELECT SUM(`weight`) as `weight`
                    FROM purchase_items,purchases,years
                    WHERE purchase_items.purchase_id=purchases.id AND years.id=purchases.year_id AND state=1
                    AND `user_id`='$row->id'")[0]->weight+0);
                }else{
                    return format_amount(DB::select("SELECT SUM(`weight`) as `weight`
                    FROM purchase_items,purchases,years
                    WHERE purchase_items.purchase_id=purchases.id AND years.id=purchases.year_id AND years.id='".session()->get('year_id')."'
                    AND `user_id`='$row->id'")[0]->weight+0);
                }
                }),
            Column::make('Qte livrée (Kg)')
                ->format(function ($value, $column, $row) {
					
                
			    	if(is_null(session()->get('year_id'))){
    
                		return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                            AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchase_items.status='CORRECT' AND  purchases.year_id= years.id AND years.state=1
                            AND users.id=purchases.user_id AND `user_id`='$row->id'")[0]->total_weight+0);
                    }else{
                    	
                		return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                            AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchase_items.status='CORRECT' AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND `user_id`='$row->id'")[0]->total_weight+0);
                    }
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "Détails";
                    $linkTwo = route('backend.purchases.user', ['user' => $row]);
                    $nameThree = "";
                    $linkThree = "";
                
                	if(auth()->user()->type="CONSEIL"){
                    	// dd($row);
	                    $nameThree = $row->is_active ==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                     	$linkThree = route('backend.users.status', ['user' => $value]);
	                    // $linkThree =  '#';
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
	    				return format_amount($object_solde->object[0]->balance);
               		else
                    	return 0;
                
                }),
            Column::make('Qte achetée (Kg)')
                ->format(function ($value, $column, $row) {
                    //return $row->quantityBuyed();
                
		    	if(is_null(session()->get('year_id'))){
                    return format_amount(DB::select("SELECT SUM(`weight`) as `weight`
                    FROM purchase_items,purchases,years
                    WHERE purchase_items.purchase_id=purchases.id AND years.id=purchases.year_id AND state=1
                    AND `user_id`='$row->id'")[0]->weight+0);
                }else{
                    return format_amount(DB::select("SELECT SUM(`weight`) as `weight`
                    FROM purchase_items,purchases,years
                    WHERE purchase_items.purchase_id=purchases.id AND years.id=purchases.year_id AND years.id='".session()->get('year_id')."'
                    AND `user_id`='$row->id'")[0]->weight+0);
                }
                }),
            Column::make('Qte livrée (Kg)')
                ->format(function ($value, $column, $row) {
					
                
			    	if(is_null(session()->get('year_id'))){
    
                		return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                            AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchase_items.status='CORRECT' AND  purchases.year_id= years.id AND years.state=1
                            AND users.id=purchases.user_id AND `user_id`='$row->id'")[0]->total_weight+0);
                    }else{
                    	
                		return format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                            AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchase_items.status='CORRECT' AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND `user_id`='$row->id'")[0]->total_weight+0);
                    }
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
    
    	if(auth()->user()->type=="DELEGATION"){
        
    		return User::query()
            	->where('type', '=', 'DELEGUE')
            	->with('agribusiness')
           		->whereHas('agribusiness', function ($query) {
                	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	})
            	->when($this->getFilter('search'), function ($query, $search) {
                	$query->where('reference', 'like', '%'.$search.'%');
                	$query->orWhere('lastname', 'like', '%'.$search.'%');
                	$query->orWhere('firstname', 'like', '%'.$search.'%');
                	$query->orWhere('email', 'like', '%'.$search.'%');
                	$query->orWhere('phone', 'like', '%'.$search.'%');
                	$query->orWhere('username', 'like', '%'.$search.'%');
            	});
        
        }
    
        return User::query()
            ->retrievingByType()
            //->orderBy('lastname')
            //->orderBy('firstname')
            ->where('type', '=', 'DELEGUE')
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
