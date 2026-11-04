<?php

namespace App\Http\Livewire\Year;

use App\Models\Lot;
use App\Models\Year;
use App\Models\Chargement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Storage;
use App\Models\User;

class ChargementTable extends DataTableComponent
{
    use LivewireAlert;
    
    public $year;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus'
    ];

    public array $bulkActions = [
        //'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];
    
    protected string $tableName = 'lots';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        //dd($data);
        return Excel::download(new ExportExcel($data), 'document-liste-des-chargemeents-'.date('d-m-Y-H-m').'.xlsx');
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
                'Spéculation'=> $row->speculation->speculation_name,
                'statut'=>$row->status,
                'Date'=>date("d-m-Y",strtotime($row->date)),
            ];
        }
        return $data;
    }

    public $lot;

    public $selectedStatus;
    public $usernametest;
    /**
     * ⚠️ L'IDENTIFIANT LIVEWIRE EST TRANSMIS AU PARENT.
     *
     * Livewire construit chaque composant avec son identifiant : new Table($id).
     * Ce constructeur appelait le constructeur parent SANS le transmettre : le
     * parent en tirait un nouveau au hasard à chaque requête, et le composant
     * changeait d'identité d'un clic à l'autre.
     */
    public function __construct($id = null)
    {
        parent::__construct($id);
        $this->selectedStatus = 'tout';
    }

    public function mount()
    {
        $this->lot = new Lot();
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
                
            }),
           
            Column::make('Quantité demandée (Kg)','quantity')
            ->format(function($value, $column, $row){
                $data = $value;
                return view('backend.actions.html', compact('data'));
            }),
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
                $linkFour = '';
                $linkTwo = '';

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
                    $nameTwo = 'Détails';
                    $linkTwo = route('backend.chargement_items.index',['id'=>$row->id]);
                }

                if(Gate::check('CHARGEMENT SUPPRESSION') && $row->status=='En attente'){
                    $nameFour = 'Supprimer';
                    //$linkFour =  route('backend.chargements.destroy', $row->id);
                }

           		if(Gate::check('CHARGEMENT EDITION') &&  $row->status=='En attente') {
           			$nameOne = "Modifier";
        		}
                
                //$linkTwo = route('backend.chargement_items.index',['id'=>$row->id]);
                //return view('backend.chargement.actions', compact('nameOne','nameThree','nameTwo','linkTwo','row'));
                return view('backend.chargement.actions', compact('nameOne','nameTwo','nameFour','linkTwo','linkFour','row'));
            })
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
                                    ->where('year_id', $this->year->id)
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
                                    })->whereIn('user_id', $userCoopId);

                                    if($this->selectedStatus !=='tout'){
                                        if($this->selectedStatus == 'en attente'){
                                          $chargements->where('status','En attente');
                                        }elseif($this->selectedStatus == 'terminé'){
                                          $chargements->where('status','=','Terminé');
                                        }else{
                                            $chargements->where('status','=','En pause');
                                        }
                                      }
                                    
            return $chargements;
        }

        return Chargement::query()
            ->orderByDesc('created_at')
            ->when($this->getFilter('search'), function ($query, $search) {
                 $query->where('delegation_name', 'like', '%'.$search.'%');
            });
    }

    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }
}
