<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Lot;
use App\Models\User;
use App\Models\Year;
use App\Models\Storage;
use App\Models\Chargement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\ChannelManager;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class ChargementTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus'
    ];
    public $lot;
    public $selectedStatus;
    public $usernametest;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->selectedStatus = 'tout';
    }

    public function getStatus($value){
        $this->selectedStatus = $value;
        //dd($this->selectedStatus);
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

    protected string $tableName = 'lots';

    public function exportSelected()
    {
        $queryChargement = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
            'selectedStatus' => $this->selectedStatus
        ];
        
        $this->emit('openModal', 'chargement.chargement-excel',['queryChargement'=>$queryChargement]);
       // $data = $this->getDataForExcel();
        //dd($data);
        //return Excel::download(new ExportExcel($data), 'document-liste-des-chargemeents-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
            $storage='';
            if(isset($row->storages[0]))
            {
                $storage = Storage::where('id','=',$row->storages[0]->id)->first();
                $storage = $storage->name;
            }else{
                $storage= 'aucun magasin';
            }

            $data[] = [
                'Référence'=>$row->reference,
                'Magasin'=>$storage,
                'Quantité demandé (Kg)'=>$row->quantity,
                'Quantité chargée (Kg)'=>$row->chargementItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0),
                'Produit'=> $row->speculation->speculation_name,
                'statut'=>$row->status,
                'Date'=>date("d-m-Y",strtotime($row->date)),
            ];
        }
        return $data;
    }

    public function mount()
    {
        $this->lot = new Lot();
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
            Column::make('Référence','reference'),
            Column::make('Magasin','storage_id')
            ->format(function($value, $column, $row) {
                if(isset( $row->storages->first()->name)){
                    return $row->storages->first()->name;
                }
                
            })->addAttributes(['style' => 'width: 30px;']),
           
            Column::make('Quantité demandée (Kg)','quantity')
            ->format(function($value, $column, $row){
                $data = $value;
                return view('backend.actions.html', compact('data'));
            })->addAttributes(['style' => 'width: 20px;']),

            Column::make('Quantité chargée (Kg)')
            ->format(function ($value, $column, $row) {
                $data =  $row->chargementItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0);
                return view('backend.actions.html', compact('data'));
            }),
            Column::make('Produit')
            ->format(function ($value, $column, $row) {
                
                return $row->speculation->speculation_name;

            }),
            Column::make('Statut','')
            ->format(function ($value, $column, $row) {

                $load_quantity = $row->chargementItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0);
                //dd($row->status);
                //return $row->status == 'Terminé' ? 'Chargement Terminé' : 'Chargement initié';
                    //dd( $load_quantity);
                    // if($row->status=="En pause")
                    // {
                    //     return 'Chargement En Pause';
                    // }
                    // elseif ($load_quantity == 0) {
                    //    return 'Chargement initié';
                    // } elseif ( $load_quantity > 0 && $load_quantity < $row->quantity ) {
                    //    return 'Chargement En Cours';
                    // }else{
                    //    return 'Chargement Terminé';
                    // }
                 //return $load_quantity==$row->quantity ? 'Chargement Terminé' : 'Chargement initié';
                 //dd($row);
                 return 'Chargement '.$row->status;

            }),
            Column::make('Date','')
            ->format(function ($value, $column, $row) {
                return date("d-m-Y",strtotime($row->date));
            }),
            Column::make('Actions', 'id')
            ->format(function($value, $column, $row) {

                $nameOne = '';
                $nameTwo = '';
                $nameThree = '';
                $nameFour = '';
                $nameFive = '';
                $linkFour = '';
                $linkTwo = '';
                $linkFive = '';

                $load_quantity = $row->chargementItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0);

           		// if(Gate::check('CHARGEMENT DETAIL AJOUT') && $load_quantity<$row->quantity) {
                //     $nameThree = 'Ajouter un chargement';
                // }

                if(Gate::check('CHARGEMENT TRANSFERT') && $load_quantity == $row->quantity) {
                    $nameThree = 'Transferer';
                    //$linkThree = route('backend.chargement_transfert',['id'=>$row->id]);
                }

           		if(Gate::check('CHARGEMENT DETAIL LISTE')&& $load_quantity !=0) {
                    if($row->status == 'Terminé' || $row->status == 'En pause'){
                        $nameTwo = 'Détails';
                        $linkTwo = route('backend.chargement_items.index',['id'=>$row->id]);
                    }
                }
                if($row->status != 'Terminée'){

                    if(Gate::check('CHARGEMENT SUPPRESSION') && $row->status=='En attente'){
                        $nameFour = 'Supprimer';
                        //$linkFour =  route('backend.chargements.destroy', $row->id);
                    }
                
                }
           		if(Gate::check('CHARGEMENT EDITION') &&  ($row->status=='En attente' || $row->status =='En pause' || $row->status =='Démarrer')) {
           			$nameOne = "Modifier";
        		}

                $nameFive = 'reclamation';
                $linkFive = 'chargement.reclamation-chargement';

                
                // if(Gate::check('CHARGEMENT EDITION') ) {
                //     $nameOne = "Modifier";
                // }
                
                //$linkTwo = route('backend.chargement_items.index',['id'=>$row->id]);
                //return view('backend.chargement.actions', compact('nameOne','nameThree','nameTwo','linkTwo','row'));
                return view('backend.chargement.actions', compact('nameOne','nameTwo','nameFour','linkTwo','linkFour', 'nameFive', 'linkFive','row'));
            })->addAttributes(['style' => 'width: 30px;'])
        ];
    }

    public function query(): Builder
    {
        $usersCoop = User::where('agribusiness_id','=',auth()->user()->agribusiness_id)->get();
        $userCoopId = [];

        foreach ($usersCoop as $key => $value) {
            $userCoopId[] = $value->id;
        }

        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {

            $chargements= Chargement::query()
                                    ->orderByDesc('created_at')
                                   
                                    ->with('speculation','storages')
                                    ->when($this->getFilter('search'), function ($query, $search) {
                                        $query->where('reference', 'like', '%'.$search.'%')
                                              ->orWhere('quantity', 'like', '%'.$search.'%')
                                              ->orWhere('load_quantity', 'like', '%'.$search.'%')
                                              ->orWhereHas('speculation',function($subquery) use ($search){
                                                 $subquery->where('speculation_name','like','%'.$search.'%');
                                              })
                                              ->orWhereHas('storages',function($subquery) use ($search){
                                                $subquery->where('name','like','%'.$search.'%');
                                             });
                                    })->whereIn('user_id', $userCoopId)
                                    ->when($this->getFilter('start_date'), function ($query, $startDate) {
                                        $query->whereDate('created_at', '>=', $startDate);
                                    })
                                    ->when($this->getFilter('end_date'), function ($query, $endDate) {
                                        $query->whereDate('created_at', '<=', $endDate);
                                    });

                                    if($this->selectedStatus !=='tout'){
                                        if($this->selectedStatus == 'en attente'){
                                          $chargements->where('status','En attente');
                                        }elseif($this->selectedStatus == 'terminé'){
                                          $chargements->where('status','=','Terminé');
                                        }elseif($this->selectedStatus == 'Démarré'){
                                            $chargements->where('status','=','Démarré');
                                        }else{
                                            $chargements->where('status','=','En pause');
                                        }
                                      }
                                    
            return $chargements;
        }

        // if (auth()->user()->type == "ADG") {
        //     //dd()
        //     //$chargements = DB::table("chargements")->where('status','=','Terminé')->first();
        //     //dd($chargements);
        //     $chargements = Chargement::query()
        //     ->orderByDesc('created_at')
           
        //     ->when($this->getFilter('search'), function ($query, $search) {

        //          $query->where('reference', 'like', '%'.$search.'%');
        //          $query->orWhere('quantity', 'like', '%'.$search.'%');
        //          $query->orWhere('status', 'like', '%'.$search.'%');
        //          $query->orWhere('created_at', 'like', '%'.$this->revertDate($search).'%');

        //          $query->orWhereHas('speculation', function($query) use ($search){
        //                 $query->where('speculation_name', 'like','%'.$search.'%');
        //          });
        //          $query->orWhereHas('storages', function($query) use ($search){
        //             $query->first()->where('name', 'like','%'.$search.'%');
        //          });

        //     })->where('user_id', auth()->user()->id);

        //     if($this->selectedStatus !=='tout'){
        //         if($this->selectedStatus == 'en attente'){
        //           $chargements->where('status','En attente');
        //         }elseif($this->selectedStatus == 'terminé'){
        //           $chargements->where('status','=','Terminé');
        //         }else{
        //             $chargements->where('status','=','En pause');
        //         }
        //       }
        //     return $chargements;
        // }

        return Chargement::query()
            ->orderByDesc('created_at')
            ->when($this->getFilter('search'), function ($query, $search) {
                 $query->where('delegation_name', 'like', '%'.$search.'%');
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }

    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }
}

