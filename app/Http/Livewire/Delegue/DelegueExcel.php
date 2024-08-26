<?php

namespace App\Http\Livewire\Delegue;

use App\Models\User;
use App\Models\Year;
use Livewire\Component;
use App\Models\Speculation;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class DelegueExcel extends Component
{
    public $date_debut, $date_fin;
    public $year;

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
        return Excel::download(new ExportExcel($data), 'document-liste-des-délégués-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExcel(){

        $data = [];
        if($this->query()->get()->count()> 0){
            foreach ($this->query()->get() as $row) {

                if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER"){
                    $data[]=[
                        'Matricule'=>$row->reference,
                        'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                        'Contact'=>$row->phone,
                        'Coopérative'=>$row->agribusiness->sigle,
                        'Qte achetée (Kg)'=> $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                                        return $t + $item->weight;
                                                    }, 0));
                                            }, 0),
    
                       ];
                }else{
                        $object_solde = $row->getSoldeByUser();
    
                        if(isset($object_solde->object) && count($object_solde->object)>0){
                            $solde=format_amount($object_solde->object[0]->balance).' FCFA';
                        }else{
                            $solde='0';
                        }
    
    
                    $data[]=[
                        'Matricule'=>$row->reference,
                        'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                        'Contact'=>$row->phone,
                        'Coopérative'=>$row->agribusiness->sigle,
                        'solde (FCFA)'=>$solde,
                        'Qte achetée (Kg)'=> $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                                        return $t + $item->weight;
                                                    }, 0));
                                            }, 0),
    
                       ];
                }
    
            }
        }else{
            $data[]=[
                'Matricule'=>'',
                'Nom & Prénoms'=>'',
                'Contact'=>'',
                'Coopérative'=>'',
                'solde (FCFA)'=>'',
                'Qte achetée (Kg)'=> ''
               ];
        }
       
        return $data;
    }


    public function query(): Builder
    {

        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));

    	if(auth()->user()->type=="DELEGATION" || auth()->user()->type=="CONSEIL" || auth()->user()->type=="AUTRES"){

    		
            $query = User::query()
                ->where('type', '=', 'DELEGUE')  // Ajout de cette condition pour filtrer par type
                ->with('agribusiness')
                ->orderByDesc('created_at');
                
                if ($this->date_debut && $this->date_fin) {
                    $query->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
                } elseif ($this->date_debut) {
                    $query->where('created_at', '>=', $this->date_debut);
                } elseif ($this->date_fin) {
                    $query->where('created_at', '<=', $this->date_fin);
                }
            return $query;
        }

        if(auth()->user()->type=="COOPERATIVE" || auth()->user()->type=="COOPERATIVE-SUPERVISEUR"){
            $query =  User::query()
            ->where('type', '=', 'DELEGUE')
            	->with('agribusiness')
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
           		// ->whereHas('agribusiness', function ($query) {
                // 	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	// })
                ->orderByDesc('created_at');

                if ($this->date_debut && $this->date_fin) {
                    $query->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
                } elseif ($this->date_debut) {
                    $query->where('created_at', '>=', $this->date_debut);
                } elseif ($this->date_fin) {
                    $query->where('created_at', '<=', $this->date_fin);
                }

                return $query;
        }

       
            $query =  User::query()
            ->retrievingByType()
            ->orderByDesc('created_at')
            ->where('type', '=', 'DELEGUE')
            ->orderByDesc('created_at')
            ->with('agribusiness');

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
        return view('livewire.delegue.delegue-excel');
    }
}
