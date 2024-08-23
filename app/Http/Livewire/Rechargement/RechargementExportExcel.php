<?php

namespace App\Http\Livewire\Rechargement;


use Livewire\Component;
use App\Models\Rechargement;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Auth;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Database\Eloquent\Builder;

class RechargementExportExcel extends Component
{
    public $selectedStatus;
    public $date_debut, $date_fin;

    public function __construct()
    {
        parent::__construct();
        $this->selectedStatus = 'tout';
    }

    public function rules()
    {
        $rules = [
            'date_debut' => 'required|date',
            'date_fin' => 'required|after:date_debut'
        ];

        return $rules;
    }

    public function getStatus($value){

        $this->selectedStatus = $value;
    }



    public function mount()
    {
       
    }

    public function exportSelected()
    {
        $this->validate();
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-historique-rechargement'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExcel(){

        $data = [];
        if($this->query()->get()->count()>0){
            foreach ($this->query()->get() as $row) {

                if($row->status=="PENDING"){
                    $status = 'EN ATTENTE';
                }else{
                    $status = 'EFFECTUE';
                }
              $data[]= [
                'Intitule'=>$row->title,
                'Initiateur'=>$row->user->lastname.' '.$row->user->firstname,
                'Montant (FCFA)'=>$row->amount,
                'Statut'=>$status,
                'Date de la Demande'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
              ];
              
            }
        }else{
            $data[]= [
                'Intitule'=>'',
                'Initiateur'=>'',
                'Montant (FCFA)'=>'',
                'Statut'=>'',
                'Date de la Demande'=>'',
              ];
        }
       

        return $data;
        
    }

    public function query(): Builder
    {
       
            $agribusiness_id = Auth::user()->agribusiness_id;
        
            $query = Rechargement::query()
                        ->orderBy('created_at','DESC')
                        ->where(function ($query) {
                            $query
                                ->where('type', 'BANQUE')
                                ->orWhereNull('type');
                        })
                        ->with('user')
                        ->whereHas('user', function($query) use ($agribusiness_id){
                            $query->where('agribusiness_id','=',$agribusiness_id);
                        });

                        if($this->selectedStatus !=='tout'){
                          if($this->selectedStatus == 'en attente'){
                            $query->where('status','PENDING');
                          }else{
                            $query->where('status','<>','PENDING');
                          }
                        }

                        if ($this->date_debut && $this->date_fin) {
                            $query->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
                        } elseif ($this->date_debut) {
                            $query->where('created_at', '>=', $this->date_debut);
                        } elseif ($this->date_fin) {
                            $query->where('created_at', '<=', $this->date_fin);
                        }

        return $query;
    }
    
    public function render()
    {
        return view('livewire.rechargement.rechargement-export-excel');
    }
}
