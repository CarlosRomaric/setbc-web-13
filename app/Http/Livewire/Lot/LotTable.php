<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use App\Models\Sealed;
use App\Models\Delegation;
use App\Models\Departement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class LotTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => 'query',
        'destroySelected'
    ];
    public $lot;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        'showSealedDeletingConfirmDialog' => 'Suppression',
    ];
    
    protected string $tableName = 'lots';

       

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function mount()
    {
        $this->lot = new Lot();
    //     if(auth()->user()->isAgribusinessAdmin()){
    //         $this->tableName = 'sealeds';
    //    }   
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
        if(auth()->user()->isAgribusinessAdmin()):
            return [
                Column::make('Code')
                    ->format(function ($value, $column, $row){
                        return $row->code;
                    }),
                // Column::make('Délégué')
                // ->format(function ($value, $column, $row){
                //     return $row->purchase->user->lastname.'  '.$row->purchase->user->firstname;
                // }),
                 Column::make('Date d\'utilisation du scellé','created_at')
                ->format(function ($value, $column, $row){
                    return $value->format('d/m/Y H:i:s');
                }),
                Column::make('Date de chargement','created_at')
                ->format(function ($value, $column, $row){
                 
                    
                    if($row->status=='chargé'){
                        return $row->sealed->chargementItem->created_at->format('d/m/Y H:i:s');
                    }else{
                       
                    }
                    
                }),
                Column::make('Status')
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

                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }

                })
                
            ];
        else:
            return [
                Column::make('Crée le', 'created_at')
                    ->format(function ($value, $column, $row) {
                        return $value->format('d/m/Y H:i:s') ;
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


    public function query(): Builder
    {
    	global $delegation_id;
    	$delegation_id = is_null(auth()->user()->agribusiness) ? null : auth()->user()->agribusiness->delegation->id;
       
        //dump(auth()->user()->agribusiness->delegation->departements->toArray());
        
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent() || auth()->user()->isPanelysAgent() || auth()->user()->isAgribusinessAdmin()):
             if(auth()->user()->isAgribusinessAdmin()){
                
                $agribusinessId = auth()->user()->agribusiness->id;
                
                
                // return PurchaseItem::query()
                // ->whereHas('purchase.user', function ($query) use ($agribusinessId) {
                //     $query->where('agribusiness_id', '=', $agribusinessId);
                // })
                // ->with('purchase.user')
                // ->when($this->getFilter('search'), function ($query, $search) {
                //     $query->where(function ($query) use ($search) {
                //         $query->where('code', 'like', '%' . $search . '%')
                //             ->orWhere(function ($query) use ($search) {
                //                 // Sous-requête pour simuler la recherche sur le statut
                //                 $query->whereIn('code', function ($subquery) use ($search) {
                //                     $chargementItems = ChargementItem::with('sealed')->get();
                //                     $codeChargement = $chargementItems->pluck('sealed.code')->toArray();
                //                     $subquery->select('code')
                //                         ->from('purchase_items')
                //                         ->whereIn('code', $codeChargement)
                //                         ->where('code', 'like', '%' . $search . '%');
                //                 });

                //                 $query->when(count($codeChargement) > 0, function ($query) {
                //                     // Si des codes existent dans $codeChargement, alors "utilisé"
                //                     $query->update(['search' => 'utilisé']);
                //                 }, function ($query) use ($search) {
                //                     // Sinon, "non utilisé"
                //                     $query->update(['search' => 'non utilisé']);
                //                 });
                //             });
                //     });
                // });

                $search = $this->getFilter('search'); // Récupère la valeur de recherche de l'utilisateur

                // Votre requête principale ici
                $query = PurchaseItem::query()
                    ->whereHas('purchase.user', function ($query) {
                        $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                    })
                    ->with('purchase.user');
                    
                $query->when($search, function($query) use ($search){
                    $query->where('code', 'like', '%' . $search . '%');
                });
                // Obtenez $codeChargement ici
                $codeChargement = ChargementItem::with('sealed')->get()->pluck('sealed.code')->toArray();

                // Traitement de la recherche
                $query->when($search === 'chargé', function ($query) use ($codeChargement) {
                    // Filtrer les résultats pour "utilisé"
                    $query->whereIn('code', $codeChargement);
                    
                });

                $query->when($search === 'non chargé', function ($query) use ($codeChargement) {
                    // Filtrer les résultats pour "non utilisé"
                    $query->whereNotIn('code', $codeChargement);
                });

               

                return $query;

    
               
             }else{ 
                return Lot::query()
                ->with(['delegation'])
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('delegation', function ($query) use ($search) {
                        $query->where('delegation_name', 'like', '%'.$search.'%');
                    });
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
                    });
            endif;
        endif;
    }

    
}
