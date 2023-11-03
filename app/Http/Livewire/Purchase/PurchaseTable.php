<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Purchase;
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

class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;
    public $selectedTypePurchase;

    protected $listeners = [
        'refreshList' => 'query',
        'getTypePurchase',
    ];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'purchases';

    public function __construct()
    {
        parent::__construct();
        $this->selectedTypePurchase = 'TOUT';
    }

    public function getTypePurchase($value){
        $this->selectedTypePurchase = $value;
        //dd($this->selectedTypePurchase);
    }

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-historique-des-achats-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
            if($row->status == 'PAYE'){

                $status = 'PAIEMENT EFFECTUÉ';

            }elseif(!empty($row->depotventes->toArray())){

                $status = 'DEPOT VENTE';

            }else{
                
                $status = 'PAIEMENT EN ATTENTE';
            }
            
            // $depotventes='';

            // if(!empty($row->depotventes->toArray())){
            //     $depotventes = 'DEPOT VENTE';
            // }else{
            //     $depotventes = '';
            // }

            $data[]=[
                'Ref/Date'=>$row->reference.' / '. date_format_fr($row->created_at),
                'Quantité achetée (Kg)'=>$row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Type d\'achat/statut'=>$row->origin.' - '.$status,
                'Coût (FCFA)'=>format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)),
                'Montant réglé : carte / espèce (FCFA)'=>format_amount($row->amount_push).' / '.format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0) - $row->amount_push),
                'Producteur'=>$row->farmer->lastname.' '.$row->farmer->firstname.' '.$row->farmer->phone,
                'Délégué'=>$row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
            ];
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
        return [
            Column::make('Ref / Date')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),
            Column::make('Quantité achetée (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.quantity', compact('row'));
                })->addClass('text-center'),
            Column::make("Type d'achat/statut", 'origin')
        		->format(function ($value, $column, $row) {
                    return view('backend.purchase.origin', compact('row'));
                }),
            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));
                }),
            Column::make('Montant réglé : carte / espèce (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.amount', compact('row'));
                }),
            Column::make('Producteur', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullname', compact('row'));
                })
                ->asHtml(),
            Column::make('Délégué', 'id')
                ->format(function ($value, $column, $row) {
                    //return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                    return view('backend.purchase.fullnameDelegue', compact('row'));
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('ACHAT DETAIL')) {
                        
                        $nameTwo = "Consulter";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    

    public function query(): Builder
    {

        $agribusiness_id = session()->get('agribusiness_id');
        $year_id = session()->get('year_id');
        $year_purchase_id = session()->get('year_purchase_id');


        if (auth()->user()->type == "DELEGATION") {

            if(isset($year_purchase_id) && !is_null($year_purchase_id)){

                $purchases = Purchase::query()
                    ->with('user', 'farmer', 'purchaseItems','year')
                    ->latest('created_at')
                    ->whereHas('year', function ($query) {
                        $query->where('id', '=',session()->get('year_purchase_id'));
                    })
                    ->whereHas('user', function ($query) {
                        $query->whereHas('agribusiness', function ($query) {
                            $query->where('delegation_id', '=', auth()->user()->delegation_id);
                        });
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%'.$search.'%');
                    $query->orWhere('type', 'like', '%'.$search.'%');
                    $query->orWhere('origin', 'like', '%'.$search.'%');
                    $query->orWhere('status', 'like', '%'.$search.'%');
                    $query->orWhere('certifications', 'like', '%'.$search.'%');
                    $query->orWhereHas('purchaseItems', function ($query) use ($search) {
                        $query->where('code', 'like', '%'.$search.'%');
                    });
                    $query->orWhereHas('farmer', function ($query) use ($search) {
                        $query->where('lastname', 'like', '%'.$search.'%');
                        $query->orWhere('firstname', 'like', '%'.$search.'%');
                        $query->orWhere('phone', 'like', '%'.$search.'%');
                        $query->orWhere('residence', 'like', '%'.$search.'%');
                        $query->orWhere('delegation', 'like', '%'.$search.'%');
                    });
                    $query->orWhereHas('user', function ($query) use ($search) {
                        $query->where('lastname', 'like', '%'.$search.'%');
                        $query->orWhere('firstname', 'like', '%'.$search.'%');
                        $query->orWhere('phone', 'like', '%'.$search.'%');
                        $query->orWhere('email', 'like', '%'.$search.'%');
                        $query->orWhere('username', 'like', '%'.$search.'%');
                    });
                    $query->orWhereHas('year', function ($query) use ($search) {
                        $query->where('name', 'like', '%'.$search.'%');
                        $query->orWhere('price', 'like', '%'.$search.'%');
                    });
                });

                if($this->selectedTypePurchase !=='TOUT'){
                    if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
                }

                return $purchases;

            }else{
                $purchases = Purchase::query()
                    ->with('user', 'farmer', 'purchaseItems','year')
                    ->latest('created_at')
                    ->whereHas('year', function ($query) {
                        $query->where('state', '=', 1);
                    })
                    ->whereHas('user', function ($query) {
                        $query->whereHas('agribusiness', function ($query) {
                            $query->where('delegation_id', '=', auth()->user()->delegation_id);
                        });
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%'.$search.'%');
                    $query->orWhere('type', 'like', '%'.$search.'%');
                    $query->orWhere('origin', 'like', '%'.$search.'%');
                    $query->orWhere('status', 'like', '%'.$search.'%');
                    $query->orWhere('certifications', 'like', '%'.$search.'%');
                    $query->orWhereHas('purchaseItems', function ($query) use ($search) {
                        $query->where('code', 'like', '%'.$search.'%');
                    });
                    $query->orWhereHas('farmer', function ($query) use ($search) {
                        $query->where('lastname', 'like', '%'.$search.'%');
                        $query->orWhere('firstname', 'like', '%'.$search.'%');
                        $query->orWhere('phone', 'like', '%'.$search.'%');
                        $query->orWhere('residence', 'like', '%'.$search.'%');
                        $query->orWhere('delegation', 'like', '%'.$search.'%');
                    });
                    $query->orWhereHas('user', function ($query) use ($search) {
                        $query->where('lastname', 'like', '%'.$search.'%');
                        $query->orWhere('firstname', 'like', '%'.$search.'%');
                        $query->orWhere('phone', 'like', '%'.$search.'%');
                        $query->orWhere('email', 'like', '%'.$search.'%');
                        $query->orWhere('username', 'like', '%'.$search.'%');
                    });
                    $query->orWhereHas('year', function ($query) use ($search) {
                        $query->where('name', 'like', '%'.$search.'%');
                        $query->orWhere('price', 'like', '%'.$search.'%');
                    });
                });

                if($this->selectedTypePurchase !=='TOUT'){
                    if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
                }


                return $purchases;
            }
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id) && auth()->user()->isAdmin() && !isset($agribusiness_id)) {

            $purchases = Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
            ->where('year_id', '=', session()->get('year_purchase_id'))
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->where('reference', 'like', '%'.$search.'%');
            	$query->orWhere('type', 'like', '%'.$search.'%');
            	$query->orWhere('origin', 'like', '%'.$search.'%');
            	$query->orWhere('status', 'like', '%'.$search.'%');
            	$query->orWhere('certifications', 'like', '%'.$search.'%');
            	$query->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                	$query->orWhere('price', 'like', '%'.$search.'%');
                });
            });
            
            if($this->selectedTypePurchase !=='TOUT'){
                if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
              }

            
            return $purchases; 
        }


        if (isset($year_id) && !is_null($year_id) && auth()->user()->isAdmin()) {

            $purchases = Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
            ->where('year_id', '=', session()->get('year_id'))
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->where('reference', 'like', '%'.$search.'%');
            	$query->orWhere('type', 'like', '%'.$search.'%');
            	$query->orWhere('origin', 'like', '%'.$search.'%');
            	$query->orWhere('status', 'like', '%'.$search.'%');
            	$query->orWhere('certifications', 'like', '%'.$search.'%');
            	$query->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                	$query->orWhere('price', 'like', '%'.$search.'%');
                });
            });

            
            if($this->selectedTypePurchase !=='TOUT'){
                 if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                     
                       $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                     
                    
                    }
              }

           

            return $purchases;
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {

            $purchases = Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
            ->whereHas('farmer', function ($query) {
                // $query->where('agribusiness_id', '=', session()->get('agribusiness_id'));
                // var_dump( auth()->user()->agribusiness_id);
            })
           	->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            })
           	->whereHas('user', function ($query) {
	            $query->whereHas('agribusiness', function ($query) {
    	       		$query->where('agribusiness_id', '=', session()->get('agribusiness_id'));
    	       	});
            })
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->where('reference', 'like', '%'.$search.'%');
            	$query->orWhere('type', 'like', '%'.$search.'%');
            	$query->orWhere('origin', 'like', '%'.$search.'%');
            	$query->orWhere('status', 'like', '%'.$search.'%');
            	$query->orWhere('certifications', 'like', '%'.$search.'%');
            	$query->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                	$query->orWhere('price', 'like', '%'.$search.'%');
                });
            });

            
            if($this->selectedTypePurchase !=='TOUT'){
                 if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
              }

           

            return $purchases;
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $purchases = Purchase::query()
                ->with('user', 'farmer', 'purchaseItems','year')
                ->latest('created_at')
            	->whereHas('year', function ($query) {
                	$query->where('state', '=', 1);
            	})
                ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference', 'like', '%'.$search.'%');
                $query->orWhere('type', 'like', '%'.$search.'%');
                $query->orWhere('origin', 'like', '%'.$search.'%');
                $query->orWhere('status', 'like', '%'.$search.'%');
                $query->orWhere('certifications', 'like', '%'.$search.'%');
                $query->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('price', 'like', '%'.$search.'%');
                });
            });

            
            if($this->selectedTypePurchase !=='TOUT'){
                 if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
              }

           

            return $purchases;
        }

        if(isset($year_purchase_id) && !is_null($year_purchase_id)){

	        $purchases = Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
           	->whereHas('year', function ($query) {
                $query->where('id', '=',session()->get('year_purchase_id'));
            })
           	->whereHas('user.agribusiness', function ($query) {
    	       	$query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
            })
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->where('reference', 'like', '%'.$search.'%');
            	$query->orWhere('type', 'like', '%'.$search.'%');
            	$query->orWhere('origin', 'like', '%'.$search.'%');
            	$query->orWhere('status', 'like', '%'.$search.'%');
            	$query->orWhere('certifications', 'like', '%'.$search.'%');
            	$query->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                	$query->orWhere('price', 'like', '%'.$search.'%');
                });
            });
           
            if($this->selectedTypePurchase !=='TOUT'){
                if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
              }

            return $purchases;
        }

        $purchases = Purchase::query()
            ->latest('created_at')
            ->with('user', 'farmer', 'purchaseItems','year')
           	->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            })
           	->whereHas('user', function ($query) {
	            $query->whereHas('agribusiness', function ($query) {
    	       		$query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
    	       	});
            })
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->where('reference', 'like', '%'.$search.'%');
            	$query->orWhere('type', 'like', '%'.$search.'%');
            	$query->orWhere('origin', 'like', '%'.$search.'%');
            	$query->orWhere('status', 'like', '%'.$search.'%');
            	$query->orWhere('certifications', 'like', '%'.$search.'%');
            	$query->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'like', '%'.$search.'%');
                });
                $query->orWhereHas('farmer', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('residence', 'like', '%'.$search.'%');
                    $query->orWhere('delegation', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('user', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                });
            	$query->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%');
                	$query->orWhere('price', 'like', '%'.$search.'%');
                });
            });
           
            if($this->selectedTypePurchase !=='TOUT'){
                 if($this->selectedTypePurchase == 'PAIEMENT EFFECTUÉ'){
                      $purchases->where('status','PAYE')
                                ->with('depotventes')
                                ->orWhereHas('depotventes',function($query){
                                    $query->where('depotventes.status',1);
                                });
                    }
                    if($this->selectedTypePurchase == 'PAIEMENT EN ATTENTE'){
                      $purchases->where('status','IMPAYE')
                                ->orWhereNull('status');
                    }
                    if($this->selectedTypePurchase == 'DEPOT VENTE'){
                      $purchases->with('depotventes')
                                ->whereHas('depotventes', function($query){
                                    $query->where('depotventes.status','<>',1);
                                });
                    } 
              }

            return $purchases;
    }
}
