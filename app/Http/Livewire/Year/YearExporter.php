<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\SendYearExcel;
use App\Models\Year;
use Illuminate\Database\Eloquent\Builder;

class YearExporter extends component
{
    public $dateDebut, $dateFin; 
    public $nbreData;
    public $isOpen = 0;
   
    
    public function rules()
    {
        return [
            'dateDebut'=>'required|date',
            'dateFin'=>'required|date|after:dateDebut'
        ];
    }

    public function messages()
    {
        return [
            'dateDebut.required'=>'la date de début est obligatoire',
            'dateDebut.date'=>'Cette information doit être une date',
            'dateFin.required'=>'la date de fin est obligatoire',
            'dateFin.date'=>'la date de fin doit être une date',
            'dateFin.after'=>'la date de fin doit être plus récente que la date de début'
        ];
    }

    public function create()
    {
        $this->openModal();

    }

    public function openModal(){
        $this->isOpen = true;
        $this->resetInput();
    }

    public function closeModal(){
        $this->resetInput();
        $this->isOpen = false;
    }

    public function resetInput(){
        $this->dateDebut= '';
        $this->dateFin= '';
    }

   
    public function export()
    {
        $this->validate();
        //dd('test');
        //SendYearExcel::dispatch($this->dateDebut, $this->dateFin);
        //dd('test');
        ///dd($this->exportSelected());
        $this->exportSelected();
        // $this->closeModal();
    }

    public function exportSelected()
    {
        //dd('test');
        //dd($this->dateDebut, $this->dateFin);
        //return Excel::download(new ExportExcel([]), 'test.xlsx');
         $data = $this->getDataForExport();
        //dd($data);
        return Excel::download(new ExportExcel($data), 'document-campagne'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExport()
    {
        $data = [];
        
        foreach ($this->query()->get() as $row) {
            $state = '';
            if($row->state==1){
                $state =  'En cours';
            }
            if($row->state==3){
                $state =  'Clôturé';
            }
            if($row->state==0){
                $state =  "En attende d'activation";
            }
            $start = date('d-m-Y',strtotime($row->year_start_at));
            $end = date('d-m-Y',strtotime($row->year_end_at));

            $dataQuantityAttentue = 0;

            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
                foreach($row->quotaFarmers()->get() as $quota_farmer) {
                    $dataQuantityAttentue += $quota_farmer->quota;
                }
            else:
                if (!is_null(auth()->user()->agribusiness)) {
                    foreach(auth()->user()->agribusiness->farmers()->get() as $farmer) {
                        $dataQuantityAttentue += $farmer->QuotaFarmers->where('year_id',$row->id)->first()->quota ?? 0;
                    }
                }
            endif;

            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                $dataQuantityAchete = $row->purchases->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);

            } elseif(auth()->user()->type == 'DELEGATION') {

                $dataQuantityAchete = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row)  {
                    return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                        return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                    }, 0);
                }, 0);

            } else {

                $dataQuantityAchete = auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($row) {
                    return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }
            

            $data[] = [
                'Spéculation' => $row->speculation->speculation_name,  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Campagne' => $row->name.' '.$row->type. ' - '.$state,
                'Péridoe' => ' Du'.$start. ' -  Au '.$end,
                'Quantité attendue (KG)'=>format_double($dataQuantityAttentue),
                'Quantitée achetée (KG)'=>format_double($dataQuantityAchete),
                'Prix bord champ'=>$row->price
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }
        if(empty($data)){
           
            $data = [
                'Spéculation' =>'',  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Campagne' => '',
                'Péridoe' => '',
                'Quantité attendue (KG)'=>'',
                'Quantitée achetée (KG)'=>'',
                'Prix bord champ'=>''
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }else{
            
            return $data;
        }
       
    }

    public function query(): Builder
    {
        $query = Year::query()
            ->orderBy('created_at','DESC')
            ->with('speculation');

            if ($this->dateDebut) {
                $query->where('created_at', '>=', $this->dateDebut);
            }
        
            if ($this->dateFin) {
                $query->where('created_at', '<=', 
                $this->dateFin);
            }
        
        return $query;

    }

    public function render()
    {
        return view('livewire.year.year-exporter');
    }
}
