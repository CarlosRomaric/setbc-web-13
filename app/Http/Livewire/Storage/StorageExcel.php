<?php

namespace App\Http\Livewire\Storage;

use App\Models\Year;
use App\Models\Storage;
use Livewire\Component;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\DB;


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
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-magasins-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-magasins-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function header()
    {
        return [
            [
                'Magasin',
                'Cooperative/Acheteur',
                'Qté Receptionée Café (Kg)',
                'Qté Receptionée Cacao (Kg)',
                'Qté en stock Café (Kg)',
                'Qté en stock Cacao (Kg)'
              ]
        ];
    }

    /*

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
    */

    public function getDataForExcel()
    {
        $data = $this->query()->get()->map(function($row) {
            return [
                'Magasin' => $row->name . ' ' . $row->town,
                'Cooperative/Acheteur' => $row->cooperative_acheteur,
                'Qté Receptionée Café (Kg)' => $row->cafe_received_qty,
                'Qté Receptionée Cacao (Kg)' => $row->cacao_received_qty,
                'Qté en stock Café (Kg)' => $row->CafeStock,
                'Qté en stock Cacao (Kg)' => $row->CacaoStock,
            ];
        })->toArray();

        if (empty($data)) {
            $data[] = [
                'Magasin' => '',
                'Cooperative/Acheteur' => '',
                'Qté Receptionée Café (Kg)' => '',
                'Qté Receptionée Cacao (Kg)' => '',
                'Qté en stock Café (Kg)' => '',
                'Qté en stock Cacao (Kg)' => '',
            ];
        }

        return $data;
    }

    public function query(): Builder
    {
        $query = Storage::query()
            ->with(['agribusiness', 'agribusiness.delegation', 'buyer', 'verifiedPurchases.items.purchaseItem.purchase.year.speculation'])
            ->select([
                'storages.*',
                DB::raw("COALESCE(
                    CONCAT(agribusinesses.sigle, ' ', agribusinesses.city),
                    CONCAT(buyers.firstname, ' ', buyers.lastname, ' ', buyers.address)
                ) AS cooperative_acheteur"),
                DB::raw("SUM(CASE WHEN speculations.speculation_name = 'Café' AND verified_purchase_items.status = 'CORRECT' AND years.state = 1 THEN purchase_items.weight ELSE 0 END) AS cafe_received_qty"),
                DB::raw("SUM(CASE WHEN speculations.speculation_name = 'Cacao' AND verified_purchase_items.status = 'CORRECT' AND years.state = 1 THEN purchase_items.weight ELSE 0 END) AS cacao_received_qty")
            ])
            ->leftJoin('agribusinesses', 'storages.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('buyers', 'storages.buyer_id', '=', 'buyers.id')
            ->leftJoin('verified_purchases', 'storages.id', '=', 'verified_purchases.storage_id')
            ->leftJoin('verified_purchase_items', 'verified_purchases.id', '=', 'verified_purchase_items.verified_purchase_id')
            ->leftJoin('purchase_items', 'verified_purchase_items.purchase_item_id', '=', 'purchase_items.id')
            ->leftJoin('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->leftJoin('years', 'purchases.year_id', '=', 'years.id')
            ->leftJoin('speculations', 'years.speculation_id', '=', 'speculations.id')
            ->groupBy('storages.id');

        if (auth()->user()->type == "DELEGATION") {
            $query->whereHas('agribusiness', function ($query) {
                $query->where('delegation_id', '=', auth()->user()->delegation_id);
            });
        }

        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR") {
            $query->whereHas('agribusiness', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            });
        } else {
            $query->retrievingForAgribusinessAndBuyer();
        }

        if ($this->date_debut && $this->date_fin) {
            $query->whereBetween('storages.created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $query->where('storages.created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $query->where('storages.created_at', '<=', $this->date_fin);
        }

        return $query;
    }


    public function render()
    {
        return view('livewire.storage.storage-excel');
    }
}
