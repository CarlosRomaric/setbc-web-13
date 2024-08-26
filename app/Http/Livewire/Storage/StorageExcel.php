<?php

namespace App\Http\Livewire\Storage;

use Livewire\Component;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Storage;
use App\Models\Year;

class StorageExcel extends Component
{
    public $date_debut, $date_fin;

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
        return Excel::download(new ExportExcel($data), 'document-liste-magasins-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];

        if($this->query()->count()>0){
            foreach($this->query()->get() as $row) {

                if($row->agribusiness_id){
                    $agribusiness = $row->agribusiness->delegation->delegation_name ?? ''.$row->agribusiness->city ?? '';
                }
            
              $buyer = ($row->buyer_id)?$row->buyer->address:'';
    
              $data[]=[
                'Magasin'=> $row->name.' '.$row->town,
                'Cooperative/Acheteur'=>$row->agribusiness->sigle ?? $row->buyer->name  ?? $row->buyer->firstname.' '.$row->buyer->lastname.'-'.$buyer.'-'.$agribusiness,
                'Qté Receptionée Café (Kg)' =>$row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                    return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {
    
                            $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);
    
                            if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café' && $year->state==1)
                                return $t + $Verified_purchase_item->purchaseItem->weight;
                        }, 0));
                }, 0),
                'Qté Receptionée Cacao (Kg)'=>$row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                    return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {
    
                            $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);
    
                            if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao' && $year->state==1)
                                return $t + $Verified_purchase_item->purchaseItem->weight;
                        }, 0));
                }, 0),
                'Qté en stock Café (Kg)'=> $row->CafeStock,
                'Qté en stock Cacao (Kg)'=> $row->CacaoStock
    
              ];
            }
        }else{
            $data[]=[
                'Magasin'=>'',
                'Cooperative/Acheteur'=>'',
                'Qté Receptionée Café (Kg)' =>'',
                'Qté Receptionée Cacao (Kg)'=>'',
                'Qté en stock Café (Kg)'=> '',
                'Qté en stock Cacao (Kg)'=>''
              ];
        }
        
        return $data;
    }

    public function query(): Builder
    {
    	if (auth()->user()->type == "DELEGATION") {

    		$query =  Storage::query()
            	->with('agribusiness')
           		->whereHas('agribusiness', function ($query) {
                	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	});
            	
        }

        if(auth()->user()->type == "COOPERATIVE" || auth()->user()->type="COOPERATIVE-SUPERVISEUR"){

        $query = Storage::query()
        ->with('agribusiness')
           ->whereHas('agribusiness', function ($query) {
            $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
        });
           

        }else{
            $query = Storage::query()
                    ->retrievingForAgribusinessAndBuyer();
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
        return view('livewire.storage.storage-excel');
    }
}
