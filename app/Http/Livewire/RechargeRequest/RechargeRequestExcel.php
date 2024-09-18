<?php

namespace App\Http\Livewire\RechargeRequest;

use Livewire\Component;

use App\Models\RechargeRequest;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class RechargeRequestExcel extends Component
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
        return Excel::download(new ExportExcel($data), 'document-liste-alertes-cooperatives'.date('d-m-Y-H-m').'.xlsx');

    }

    public function getDataForExcel()
    {
        $data = [];

        if($this->query()->count()>0)
        {
            

            foreach ($this->query()->get() as $row) {
                $date = date('d-m-Y', strtotime($row->created_at));
                $heure =  date('H:i:s', strtotime($row->created_at));  

                $data[]=[
                    'Delegue/Pisteur'=>$row->user->firstname.' '.$row->user->lastname,
                    'montant'=> format_amount($row->amount).' FCFA',
                    'Date de la demande'=> $date.' '.$heure
                ];
            }
        }else{
            $data[]=[
                'Delegue/Pisteur'=>'',
                'montant'=>'',
                'Date de la demande'=>''
            ];
        }
       
        return $data;
    }

    public function query(): Builder
    {
        $customQuery = RechargeRequest::query()
 		    ->orderByDesc('created_at')
            ->with('user')
            ->where('status','=','0');

    	if(!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent()) {
        	$customQuery = $customQuery->whereHas('user', function ($query) {
               $query->where(!is_null(auth()->user()->agribusiness_id) ? 'agribusiness_id' : 'buyer_id', '=', !is_null(auth()->user()->agribusiness_id) ? auth()->user()->agribusiness_id : auth()->user()->buyer_id);
            });
        }


        if ($this->date_debut && $this->date_fin) {
            $customQuery->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $customQuery->where('created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $customQuery->where('created_at', '<=', $this->date_fin);
        }

        return $customQuery;

    }

    public function render()
    {
        return view('livewire.recharge-request.recharge-request-excel');
    }
}
