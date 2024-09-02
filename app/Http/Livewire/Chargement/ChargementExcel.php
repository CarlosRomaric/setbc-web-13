<?php

namespace App\Http\Livewire\Chargement;

use App\Models\User;
use App\Models\Storage;
use Livewire\Component;
use App\Models\Chargement;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class ChargementExcel extends Component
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

    public function __construct()
    {
        parent::__construct();
        $this->selectedStatus = 'tout';
    }

    public function exportSelected()
    {
        $this->validate();
        $data = $this->getDataForExcel();
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-des-chargements-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-des-chargements-'.date('d-m-Y-H-m').'.xlsx');
    }

    // public function getDataForExcel(){
    //     $data = [];
    //     if($this->query()->count()>0){
    //         foreach ($this->query()->get() as $row) {
    //             $storage='';
    //             if(isset($row->storages[0]))
    //             {
    //                 $storage = Storage::where('id','=',$row->storages[0]->id)->first();
    //                 $storage = $storage->name;
    //             }else{
    //                 $storage= 'aucun magasin';
    //             }
    
    //             $data[] = [
    //                 'Référence'=>$row->reference,
    //                 'Magasin'=>$storage,
    //                 'Quantité demandé (Kg)'=>$row->quantity,
    //                 'Quantité chargée (Kg)'=>$row->chargementItems->reduce(function ($t, $item) {
    //                     return $t + $item->weight;
    //                 }, 0),
    //                 'Produit'=> $row->speculation->speculation_name,
    //                 'statut'=>$row->status,
    //                 'Date'=>date("d-m-Y",strtotime($row->date)),
    //             ];
    //         }
    //     }else{
    //         $data[] = [
    //             'Référence'=>'',
    //             'Magasin'=>'',
    //             'Quantité demandé (Kg)'=>'',
    //             'Quantité chargée (Kg)'=>'',
    //             'Produit'=>'',
    //             'statut'=>'',
    //             'Date'=>'',
    //         ];
    //     }
        
    //     return $data;
    // }


    // public function query(): Builder
    // {
    //     $usersCoop = User::where('agribusiness_id','=',auth()->user()->agribusiness_id)->get();
    //     $userCoopId = [];

    //     foreach ($usersCoop as $key => $value) {
    //         $userCoopId[] = $value->id;
    //     }

    //     if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {

    //         $chargements= Chargement::query()
    //                                 ->orderByDesc('created_at')
    //                                 ->with('speculation','storages')
    //                                 ->whereIn('user_id', $userCoopId);

    //                                 if($this->selectedStatus !=='tout'){
    //                                     if($this->selectedStatus == 'en attente'){
    //                                       $chargements->where('status','En attente');
    //                                     }elseif($this->selectedStatus == 'terminé'){
    //                                       $chargements->where('status','=','Terminé');
    //                                     }else{
    //                                         $chargements->where('status','=','En pause');
    //                                     }
    //                                   }
                                    
           
    //     }else{
    //         $chargements =  Chargement::query()
    //         ->orderByDesc('created_at');
    //     }
        
       
            
            
    //     if ($this->date_debut && $this->date_fin) {
    //         $chargements->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
    //     } elseif ($this->date_debut) {
    //         $chargements->where('created_at', '>=', $this->date_debut);
    //     } elseif ($this->date_fin) {
    //         $chargements->where('created_at', '<=', $this->date_fin);
    //     }

    //     return $chargements;
        
    // }

    public function getDataForExcel()
    {
        $data = $this->query()->get()->map(function ($row) {
            $storage = isset($row->storages[0]) ? $row->storages[0]->name : 'aucun magasin';
            
            return [
                'Référence' => $row->reference,
                'Magasin' => $storage,
                'Quantité demandé (Kg)' => $row->quantity,
                'Quantité chargée (Kg)' => $row->chargementItems->sum('weight'),
                'Produit' => $row->speculation->speculation_name,
                'statut' => $row->status,
                'Date' => date("d-m-Y", strtotime($row->date)),
            ];
        })->toArray();

        if (empty($data)) {
            $data[] = [
                'Référence' => '',
                'Magasin' => '',
                'Quantité demandé (Kg)' => '',
                'Quantité chargée (Kg)' => '',
                'Produit' => '',
                'statut' => '',
                'Date' => '',
            ];
        }

        return $data;
    }

    public function query(): Builder
    {
        $userCoopId = User::where('agribusiness_id', auth()->user()->agribusiness_id)->pluck('id');

        $chargements = Chargement::query()
            ->orderByDesc('created_at')
            ->with('speculation', 'storages')
            ->when(auth()->user()->type === "COOPERATIVE" || auth()->user()->type === "COOPERATIVE-SUPERVISEUR" || auth()->user()->type === "ADG", function ($query) use ($userCoopId) {
                $query->whereIn('user_id', $userCoopId);
            })
            ->when($this->selectedStatus !== 'tout', function ($query) {
                if ($this->selectedStatus === 'en attente') {
                    $query->where('status', 'En attente');
                } elseif ($this->selectedStatus === 'terminé') {
                    $query->where('status', 'Terminé');
                } else {
                    $query->where('status', 'En pause');
                }
            });

        if ($this->date_debut && $this->date_fin) {
            $chargements->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $chargements->where('created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $chargements->where('created_at', '<=', $this->date_fin);
        }

        return $chargements;
    }



    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }

    public function render()
    {
        return view('livewire.chargement.chargement-excel');
    }
}
