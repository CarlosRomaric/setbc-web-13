<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use App\Models\Sealed;
use App\Models\Purchase;
use App\Models\Chargement;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\PurchaseItem;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class LotTable extends DataTableComponent
{
    use LivewireAlert;

    public $selectedStatus;

    protected $listeners = [
        'refreshList' => 'query',
        'destroySelected',
        'getStatus'
    ];
    public $lot;
   

    public function updatedSelectedStatus()
    {
        $this->resetPage();  
    }

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        //'exportSelected' => 'Exporter en EXCEL',
        //'showSealedDeletingConfirmDialog' => 'Suppression',
    ];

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
        $this->tableName = $this->table_name();
        $this->selectedStatus = 'tout';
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

    public function table_name(){
        if(auth()->user()->isAgribusinessAdmin()){
            return 'purchase_items';
        }else{
            return 'lots';
        }
    }
    
    //protected string $tableName = 'lots';
    protected string $tableName;



    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function mount()
    {
        $this->lot = new Lot();
    //     if(auth()->user()->isAgribusinessAdmin()){
    //         $this->tableName = 'sealeds';
    //    }   
    }

    public function getDataForExcel(){
        $data = [];
      
        if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){
            //foreach ($this->query()->get() as $row) {
            $this->query()->chunk(100, function ($rows) use (&$data) {
                foreach ($rows as $row) {
                $departement = Departement::where('id','=',$row->departement_id)->first();
                $used =  DB::table('sealeds')
                ->where('lot_id', '=', $row->id)
                ->where('statut', '=', 'USED')
                ->get()->count();


                $data[]=[
                    'Crée le'=>date('d-m-Y H:i:s', strtotime( $row->created_at)),
                    'N° Lot'=>$row->num,
                    'Departement'=>$departement->name,
                    'Restant/total'=> ($row->number - $used).'/'.$row->number
                ];
            }
        });

        if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){

            foreach ($this->query()->get() as $row) {
                
                $dateChargement='';
                if($row->status=='chargé'){
                    $dateChargement = date('d-m-Y H:i:s',strtotime($row->sealed->chargementItem->created_at));
                }else{
                    $dateChargement = '';
                }
            
            $data[]=[
                    'Code du scellé'=>$row->code,
                    'Délégué'=>$row->purchase->user->lastname.' '.$row->purchase->user->firstname,
                    'Date d\'utilisation'=> date('d-m-Y H:i:s', strtotime($row->created_at)),
                    'Date de chargement'=>$dateChargement,
                    'statut'=>$row->status
                ];
            }
       }
       return $data;
      }
    }

    public function showSealedDeletingConfirmDialog()
    {
        if (!auth()->user()->isDeveloper()) {
            $this->alert('warning', 'Vous n\'êtes pas autorisé à effectuer la suppression des scellés.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
            return;
        }

        $this->alert('warning', 'Suppression scellé', [
            'position' => 'center',
            'timer' => '',
            'toast' => false,
            'timerProgressBar' => false,
            'text' => 'Etes-vous sûr de bien vouloir supprimer les scellés sélectionnés ?',
            'showConfirmButton' => true,
            'showCancelButton' => true,
            'onConfirmed' => 'destroySelected',
            'onDismissed' => '',
            'confirmButtonText' => 'Oui',
            'cancelButtonText' => 'Non',
            'confirmButtonColor' => '#063844',
            'cancelButtonColor' => '#b8b8b8'
        ]);
    }

    public function destroySelected()
    {
        if ($this->selectedKeys() < 1) {
            $this->alert('warning', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

        } else {
            foreach ($this->selectedKeys() as $selectedKey) {
                Sealed::query()
                    ->where('statut', '=', 'NO USED')
                    ->where('lot_id', '=', $selectedKey)
                    ->delete();

                $lot = Lot::find($selectedKey);
                if ($lot->sealeds()->count() < 1) {
                    $lot->delete();
                }
            }

            $this->alert('success', 'Les scellés ont bien été supprimés.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

            $this->resetAll();
        }
    }

    

    public function columns(): array
    {
        if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()):
            return [
                Column::make('Code du scellé')
                    ->format(function ($value, $column, $row){
                        return $row->code;
                    }),
                Column::make('Délégué')
                ->format(function ($value, $column, $row){
                    //dump($row);
                    return $row->purchase->user->lastname.'  '.$row->purchase->user->firstname;
                }),
                 Column::make('Date d\'utilisation','created_at')
                ->format(function ($value, $column, $row){
                    return date('d-m-Y H:i:s', strtotime($value));
                    //return $value;

                }),
                Column::make('Date de chargement','created_at')
                ->format(function ($value, $column, $row){
                 
                    
                    if($row->status=='chargé'){
                        return date('d-m-Y H:i:s',strtotime($row->sealed->chargementItem->created_at));
                        //return $row->sealed->chargementItem->created_at;

                    }else{
                       
                    }
                    
                }),
                Column::make('Statut')
                ->format(function ($value, $column, $row){
                   return $row->status;
                }),
                Column::make('Actions')
                ->format(function($value, $column, $row){
                    $nameTwo = "";
                    $linkTwo = "";
                    if (Gate::check('SEALED LISTE')) {
                        $nameTwo = "Consulter";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $row->purchase->id,'code'=>$row->code]);

                        return view('backend.lot.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }

                })
                
            ];
        else:
            return [
                Column::make('Crée le', 'created_at')
                    ->format(function ($value, $column, $row) {
                        return date('d-m-Y H:i:s', strtotime( $value)) ;
                    }),
                Column::make('N° Lot', 'num'),
                Column::make('Département')
                    ->format(function ($value, $column, $row) {
                        $departement = Departement::where('id','=',$row->departement_id)->first();
                        return $departement->name ?? '';
                    }),
                Column::make('Restant / Total')
                    ->format(function ($value, $column, $row) {
                        $used = DB::table('sealeds')
                        ->where('lot_id', '=', $row->id)
                        ->where('statut', '=', 'USED')
                        ->get()->count();

                        return ($row->number - $used).'/'.$row->number;
                    }),
                Column::make('Action(s)')
                    ->format(function($value, $column, $row){
                        $nameTwo = "";
                        $linkTwo = "";
                        if (Gate::check('SEALED LISTE')) {
                            $nameTwo = "Consulter";
                            $linkTwo = route('backend.lots.sealeds', $row->id);

                            return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                        }

                    })
            ];
        endif;
    }

    public function getStatus($code){
        $this->selectedStatus = $code;
    }

    public function query(): Builder
    {
    	global $delegation_id;
    	$delegation_id = is_null(auth()->user()->agribusiness) ? null : auth()->user()->agribusiness->delegation->id;
       
       
        
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent() || auth()->user()->isPanelysAgent() || auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()):
             if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){
                
                $agribusinessId = auth()->user()->agribusiness->id;

                $search = $this->getFilter('search'); // Récupère la valeur de recherche de l'utilisateur

                // Votre requête principale ici
                $query = PurchaseItem::query()
                    ->whereHas('purchase.user', function ($query) use ($agribusinessId) {
                        $query->where('agribusiness_id', '=', $agribusinessId);
                    })
                    ->with('purchase.user');
                    
                $query->when($search, function($query) use ($search){
                    $query->where('code', 'like', '%' . $search);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
                
                // Optimized: Use a direct join query instead of loading all chargement items into memory
                $codeChargement = ChargementItem::join('sealeds', 'chargement_items.sealed_id', '=', 'sealeds.id')
                    ->pluck('sealeds.code')
                    ->toArray();

                if ($this->selectedStatus !=='tout') {

                    if ($this->selectedStatus === 'chargé') {
                        $query->whereIn('code', $codeChargement);
                    } elseif ($this->selectedStatus === 'non chargé') {
                        $query->whereNotIn('code', $codeChargement);
                    }
                    
                }
                
                return $query;

    
               
             }else{ 
                return Lot::query()
                ->with(['delegation'])
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('delegation', function ($query) use ($search) {
                        $query->where('delegation_name', 'like', '%'.$search.'%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
             }
               
          
          
        else:

            if (auth()->user()->isDelegation()):
                return Lot::query()
                    ->with('departement')
                    ->whereHas('departement', function ($query) {
                        $query->where('delegation_id', '=', Delegation::find(auth()->user()->delegation_id)->identifier);
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {
                        $query->whereHas('delegation', function ($query) use ($search) {
                            $query->where('delegation_name', 'like', '%'.$search.'%');
                        });
                    })->when($this->getFilter('start_date'), function ($query, $startDate) {
                        $query->whereDate('created_at', '>=', $startDate);
                    })
                    ->when($this->getFilter('end_date'), function ($query, $endDate) {
                        $query->whereDate('created_at', '<=', $endDate);
                    });
            else:
                return Lot::query()
                    ->with(['delegation'])
                    ->whereHas('delegation', function ($query) {
                        global $delegation_id;
                        $query->where('delegation_id', '=', $delegation_id);
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {
                        $query->whereHas('delegation', function ($query) use ($search) {
                            $query->where('delegation_name', 'like', '%'.$search.'%');
                        });
                    })->when($this->getFilter('start_date'), function ($query, $startDate) {
                        $query->whereDate('created_at', '>=', $startDate);
                    })
                    ->when($this->getFilter('end_date'), function ($query, $endDate) {
                        $query->whereDate('created_at', '<=', $endDate);
                    });
            endif;
        endif;
    }

    
}
