<?php

namespace App\Http\Livewire\ChargementItem;

use Livewire\Component;
use App\Models\ChargementItem;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class ChargementItemExcel extends Component
{
    public $date_debut, $date_fin;
    public $referenceChargement;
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
        $this->validate();
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-detail-chargement-du'.$this->referenceChargement.date('d-m-Y-H-m').'.xlsx');
    }


    public function getDataForExcel(){
        $data = [];
        if($this->query()->count() >0 ){
            foreach($this->query()->get() as $row){
                $data[]= [
                    'Quantité chargée (kg)'=>$row->weight,
                    'Producteur'=>$row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname,
                    'scellé'=>' '.$row->sealed->code.'',
                    'Magasinier'=> $row->user->firstname.' '.$row->user->lastname,
                    'Délégué'=>$row->sealed->purchaseItem->first()->purchase->user->lastname.' '.$row->sealed->purchaseItem->first()->purchase->user->firstname,
                    'Date'=>date("d-m-Y",strtotime($row->created_at)),
                ];
            }
        }else{
            $data[]= [
                'Quantité chargée (kg)'=>'',
                'Producteur'=>'',
                'scellé'=>'',
                'Magasinier'=> '',
                'Délégué'=>'',
                'Date'=>'',
            ];
        }
      
        return $data;
    }

    public function query(): Builder
    {
       
                $chargementItem = ChargementItem::query()
                ->with('sealed', 'user')
                ->orderByDesc('created_at')
                ->where('chargement_id', '=', session()->get('chargement_id'))
                ->whereHas('user', function ($q) {
                    $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                });
                
                if ($this->date_debut && $this->date_fin) {
                    $chargementItem->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
                } elseif ($this->date_debut) {
                    $chargementItem->where('created_at', '>=', $this->date_debut);
                } elseif ($this->date_fin) {
                    $chargementItem->where('created_at', '<=', $this->date_fin);
                }

                return $chargementItem;
          
            
    }

    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }


    public function render()
    {
        return view('livewire.chargement-item.chargement-item-excel');
    }
}
