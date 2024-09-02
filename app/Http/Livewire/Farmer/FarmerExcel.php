<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;

use Livewire\Component;
use App\Jobs\ExportExcelJob;
use App\Actions\GetSelectedYear;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class FarmerExcel extends Component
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
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-des-producteurs-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-producteurs-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        if($this->query()->count()>0)
        {
            foreach ($this->query()->get() as $row) {
                $year = (new GetSelectedYear())->run();
    
                        $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                        }, 0);
    
                        $amount_no_push = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
                        $amount_push = format_amount($row->totalPushAmountQuery($row->id));
    
                $data[]=[
                    'Matricule'=>$row->identifier,
                    'Nom et prénoms'=> $row->civility.' '.$row->lastname.' '.$row->firstname.' '.$row->phone,
                    'Département/Délégation'=>`$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                    'Qte vendue /Quota'=>$weight.' / '.$row->getQuotaFarmers(),
                    'Montant réglé (FCFA)'=>format_amount($row->totalAmountQuery($row->id)),
                    'Montant réglé en PUSH / CASH (FCFA)'=> $amount_push.' / '.$amount_no_push,
                ];
            }
        }else{
            $data[]=[
                'Matricule'=>'',
                'Nom et prénoms'=> '',
                'Département/Délégation'=>'',
                'Qte vendue /Quota'=>'',
                'Montant réglé (FCFA)'=>'',
                'Montant réglé en PUSH / CASH (FCFA)'=> '',
            ];
        }

        return $data;
    }

    public function query(): Builder
    {
    	if (auth()->user()->type == "DELEGATION") {

    		$farmer =  Farmer::query()
            	->with('purchases')
           		->whereHas('purchases', function ($query) {
                	$query->whereHas('user', function ($query) {
                        $query->whereHas('agribusiness', function ($query) {
                            $query->where('delegation_id', '=', auth()->user()->delegation_id);
                        });
                    });
            	});
        }


        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper())
        {

           
            $agribusinessId = auth()->user()->agribusiness_id; // Get the agribusiness ID
            
                $farmer = Farmer::Orderby('created_at');

        }else{

            $agribusinessId = auth()->user()->agribusiness()->first()->id;

          
            $agribusinessId = auth()->user()->agribusiness_id; // Get the agribusiness ID
            
            $farmer =  Farmer::whereHas('purchases', function ($query) use ($agribusinessId) {
                $query->whereHas('user', function ($query) use ($agribusinessId) {
                    $query->where('agribusiness_id', $agribusinessId);
                });
            });

            

        }

        if ($this->date_debut && $this->date_fin) {
            $farmer->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $farmer->where('created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $farmer->where('created_at', '<=', $this->date_fin);
        }

        

        return $farmer;
    }

    public function render()
    {
        return view('livewire.farmer.farmer-excel');
    }
}
