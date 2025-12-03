<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use Livewire\Component;
use App\Models\Delegation;
use App\Models\Departement;
use App\Jobs\ExportExcelJob;
use App\Models\PurchaseItem;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class LotExcel extends Component
{
    public $date_debut, $date_fin;
    public $selectedStatus;

    public function rules()
    {
        $rules = [
            'date_debut' => 'required|date',
            'date_fin' => 'required|after:date_debut'
        ];

        return $rules;
    }


    public function exportSelected()
    {
        //dd('test');
        $this->validate();
        $data = $this->getDataForExcel();
        //dd($data);

        // Dispatch le job
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-scellé-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        //return Excel::download(new ExportExcel($data), 'document-producteurs-'.date('d-m-Y-H-m').'.xlsx');
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
    }

    // public function getDataForExcel(){
    //     $data = [];
      
    //     if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){ 
    //          if($this->query()->count()>0){
    //             $this->query()->chunk(100, function ($rows) use (&$data){
    //                 foreach ($rows as $row) {
                    
    //                     $departement = Departement::where('id','=',$row->departement_id)->first();
    //                     $used =  DB::table('sealeds')
    //                     ->where('lot_id', '=', $row->id)
    //                     ->where('statut', '=', 'USED')
    //                     ->get()->count();


    //                     $data[]=[
    //                         'Crée le'=>date('d-m-Y H:i:s', strtotime( $row->created_at)),
    //                         'N° Lot'=>$row->num,
    //                         'Departement'=>$departement->name,
    //                         'Restant/total'=> ($row->number - $used).'/'.$row->number
    //                     ];
                    
    //                 }
    //             });
                
    //          }else{
    //                 $data[]=[
    //                     'Crée le'=>'',
    //                     'N° Lot'=>'',
    //                     'Departement'=>'',
    //                     'Restant/total'=> ''
    //                 ];
    //          }
                
    //     }

    //     if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){
    //         if($this->query()->count()>0){
    //             $this->query()->chunk(100, function ($rows) use (&$data){
    //             foreach ($rows as $row) {
                    
    //                 $dateChargement='';
    //                 if($row->status=='chargé'){
    //                     $dateChargement = date('d-m-Y H:i:s',strtotime($row->sealed->chargementItem->created_at));
    //                 }else{
    //                     $dateChargement = '';
    //                 }

    //             $data[]=[
    //                     'Code du scellé'=>$row->code,
    //                     'Délégué'=>$row->purchase->user->lastname.' '.$row->purchase->user->firstname,
    //                     'Date d\'utilisation'=> date('d-m-Y H:i:s', strtotime($row->created_at)),
    //                     'Date de chargement'=>$dateChargement,
    //                     'statut'=>$row->status
    //                 ];
    //             }
    //           });
    //         }else{
    //             $data[]=[
    //                 'Code du scellé'=>'',
    //                 'Délégué'=>'',
    //                 'Date d\'utilisation'=> '',
    //                 'Date de chargement'=>'',
    //                 'statut'=>''
    //             ];
    //         }
    //    }
    //    return $data;
      
    // }


    // public function query(): Builder
    // {
    // 	global $delegation_id;
    // 	$delegation_id = is_null(auth()->user()->agribusiness) ? null : auth()->user()->agribusiness->delegation->id;
        
    //     if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent() || auth()->user()->isPanelysAgent() || auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()):
    //          if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){
    //             //dd('test');
    //             $agribusinessId = auth()->user()->agribusiness->id;

    //             // Votre requête principale ici
    //             $lotquery = PurchaseItem::query()
    //                 ->whereHas('purchase.user', function ($query) use ($agribusinessId) {
    //                     $query->where('agribusiness_id', '=', $agribusinessId);
    //                 })
    //                 ->with('purchase.user');
                    
                
    //             // Obtenez $codeChargement ici
    //             $codeChargement = ChargementItem::with('sealed')->get()->pluck('sealed.code')->toArray();

    //             if ($this->selectedStatus !=='tout') {

    //                 if ($this->selectedStatus === 'chargé') {
    //                     $lotquery->whereIn('code', $codeChargement);
    //                 } elseif ($this->selectedStatus === 'non chargé') {
    //                     $lotquery->whereNotIn('code', $codeChargement);
    //                 }
                    
    //             }
            
               
    //          }else{ 
    //             $lotquery = Lot::query()
    //             ->with(['delegation']);
                
    //          }
          
    //     else:

    //         if (auth()->user()->isDelegation()):
    //             $lotquery = Lot::query()
    //                 ->with('departement')
    //                 ->whereHas('departement', function ($query) {
    //                     $query->where('delegation_id', '=', Delegation::find(auth()->user()->delegation_id)->identifier);
    //                 });
    //         else:
    //             $lotquery = Lot::query()
    //                 ->with(['delegation'])
    //                 ->whereHas('delegation', function ($query) {
    //                     global $delegation_id;
    //                     $query->where('delegation_id', '=', $delegation_id);
    //                 });
    //         endif;
    //     endif;

        
    //     if ($this->date_debut && $this->date_fin) {
    //         $lotquery->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
    //     } elseif ($this->date_debut) {
    //         $lotquery->where('created_at', '>=', $this->date_debut);
    //     } elseif ($this->date_fin) {
    //         $lotquery->where('created_at', '<=', $this->date_fin);
    //     }
    //     //dd($lotquery);
    //     return $lotquery;

    // }

    public function getDataForExcel()
    {
        $data = [];

        if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION" || auth()->user()->type == "DEVELOPER") { 
            $data = $this->query()->get()->map(function ($row) {
                $departement = Departement::find($row->departement_id);
                $used = DB::table('sealeds')
                    ->where('lot_id', $row->id)
                    ->where('statut', 'USED')
                    ->count();

                return [
                    'Crée le' => date('d-m-Y H:i:s', strtotime($row->created_at)),
                    'N° Lot' => $row->num,
                    'Departement' => $departement->name ?? '',
                    'Restant/total' => ($row->number - $used) . '/' . $row->number
                ];
            })->toArray();
        }

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $data = $this->query()->get()->map(function ($row) {
                $dateChargement = ($row->status == 'chargé') ? date('d-m-Y H:i:s', strtotime($row->sealed->chargementItem->created_at)) : '';

                return [
                    'Code du scellé' => $row->code,
                    'Délégué' => $row->purchase->user->lastname . ' ' . $row->purchase->user->firstname,
                    'Date d\'utilisation' => date('d-m-Y H:i:s', strtotime($row->created_at)),
                    'Date de chargement' => $dateChargement,
                    'statut' => $row->status,
                ];
            })->toArray();
        }

        if (empty($data)) {
            $data[] = [
                'Crée le' => '',
                'N° Lot' => '',
                'Departement' => '',
                'Restant/total' => '',
                'Code du scellé' => '',
                'Délégué' => '',
                'Date d\'utilisation' => '',
                'Date de chargement' => '',
                'statut' => ''
            ];
        }

        return $data;
    }


    public function query(): Builder
    {
        global $delegation_id;
        $delegation_id = auth()->user()->agribusiness->delegation->id ?? null;

        $lotquery = Lot::query();

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent() || auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
            if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
                $agribusinessId = auth()->user()->agribusiness->id;

                $lotquery = PurchaseItem::query()
                    ->whereHas('purchase.user', function ($query) use ($agribusinessId) {
                        $query->where('agribusiness_id', $agribusinessId);
                    })
                    ->with('purchase.user');

                // Optimized: Use a direct join query instead of loading all chargement items into memory
                $codeChargement = ChargementItem::join('sealeds', 'chargement_items.sealed_id', '=', 'sealeds.id')
                    ->pluck('sealeds.code')
                    ->toArray();

                if ($this->selectedStatus !== 'tout') {
                    if ($this->selectedStatus === 'chargé') {
                        $lotquery->whereIn('code', $codeChargement);
                    } elseif ($this->selectedStatus === 'non chargé') {
                        $lotquery->whereNotIn('code', $codeChargement);
                    }
                }
            } else {
                $lotquery->with('delegation');
            }
        } else {
            if (auth()->user()->isDelegation()) {
                $lotquery->with('departement')->whereHas('departement', function ($query) {
                    $query->where('delegation_id', auth()->user()->delegation_id);
                });
            } else {
                $lotquery->with('delegation')->whereHas('delegation', function ($query) use ($delegation_id) {
                    $query->where('delegation_id', $delegation_id);
                });
            }
        }

        if ($this->date_debut && $this->date_fin) {
            $lotquery->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $lotquery->where('created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $lotquery->where('created_at', '<=', $this->date_fin);
        }

        return $lotquery;
    }


    public function render()
    {
        return view('livewire.lot.lot-excel');
    }
}
