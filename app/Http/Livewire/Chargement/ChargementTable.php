<?php

namespace App\Http\Livewire\Chargement;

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
use Illuminate\Notifications\ChannelManager;

class ChargementTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];
    public $lot;
    public $usernametest;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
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
                if(isset($row->storages[0]))
                {
                    $storage = Storage::where('id','=',$row->storages[0]->id)->first();
                    return $storage->name;
                }else{
                    return '';
                }

            }),
            // Column::make('Utilisateur')
            // ->format(function ($value, $column, $row) {
            //     //dd(auth()->user()->firstname);
            //     return $row->user->firstname.' '.$row->user->lastname;

            // }),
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
        //dd($userCoopId);

        if (auth()->user()->type == "COOPERATIVE") {

            $chargements= Chargement::query()
            ->orderByDesc('created_at')
            ->whereIn('user_id', $userCoopId)
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference', 'like', '%'.$search.'%');
                $query->where('quantity', 'like', '%'.$search.'%');
            });
           
            return $chargements;
        }

        if (auth()->user()->type == "ADG") {
            //dd()
            //$chargements = DB::table("chargements")->where('status','=','Terminé')->first();
            //dd($chargements);
            return Chargement::query()
            ->orderByDesc('created_at')
            ->where('user_id', auth()->user()->id)
            ->when($this->getFilter('search'), function ($query, $search) {

                 $query->where('reference', 'like', '%'.$search.'%');
                 $query->orWhere('quantity', 'like', '%'.$search.'%');
                 $query->orWhere('status', 'like', '%'.$search.'%');
                 $query->orWhere('created_at', 'like', '%'.$this->revertDate($search).'%');
                 $query->orWhereHas('speculation', function($query) use ($search){
                        $query->where('speculation_name', 'like','%'.$search.'%');
                 });

            });
        }

        return Chargement::query()
            ->orderByDesc('created_at')
            ->when($this->getFilter('search'), function ($query, $search) {
                // $query->where('delegation_name', 'like', '%'.$search.'%');
            });
    }

    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }
}
