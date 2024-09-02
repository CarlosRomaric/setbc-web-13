<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Year;
use Livewire\Component;
use App\Models\DepotVente;
use App\Models\Speculation;
use App\Jobs\ExportExcelJob;
use App\Jobs\ExportFileExcelJob;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Mail;
use App\Jobs\DepotVenteExcelJob;

class DepotVenteExcel extends Component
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
        
        $data = $this->getDataForExport();
        
         // Dispatch le job
         //DepotVenteExcelJob::dispatch($this->query()->get(), 'c.nguetta@panelys.com', 'document-depot-vente-'.date('d-m-Y-H-m'));
         ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-depot-vente-'.date('d-m-Y-H-m'));
         
         $this->date_debut = '';
         $this->date_fin = '';
         session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-depot-vente-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExport()
    {
        $data = [];
        $statusPaiement ='';
        if($this->query()->count() > 0){
            foreach ($this->query()->get() as $row) {
                if($row->status =="1"){
                    $statusPaiement = "Paiement effectué";
                }else{
                    $statusPaiement = "Paiement non effectué";
                }
    
                $data[] = [
                    'Réference'=>$row->purchase->reference,
                    'producteur' => $row->farmer->civility." ".$row->farmer->lastname." ".$row->farmer->firstname." ".$row->farmer->phone,  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                    'Montant' => format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0)).'  FCFA',
                    'Statut de paiement'=>$statusPaiement,
                    'Quantité achetée (Kg)' => $row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0),
                    'Date d\'échéance' => date("d-m-Y", strtotime($row->due_date)),
                    // Ajoutez d'autres colonnes ici si nécessaire
                ];
            }
        }else{
            $data[] = [
                'Réference'=>'',
                'producteur' => '',  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Montant' =>'',
                'Statut de paiement'=>'',
                'Quantité achetée (Kg)' => '',
                'Date d\'échéance' =>'',
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }
      
        
        return $data;
    }



    public function query():Builder{

        $speculation_id = session()->get('speculation_id');
        if(is_null($speculation_id))
        {
            $speculation_id = Speculation::where('speculation_name','Cacao')->get()->first()->id;
        }

        if ($speculation_id !== 'tout') {
            $year_id = Year::where('speculation_id',$speculation_id)->where('state',1)->get()->first()->id;

            return Depotvente::query()
            ->latest('created_at')
            ->where('status',0)
            ->with('farmer','agribusiness','purchase')
            ->where('agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
            ->whereHas('purchase', function($query)use($year_id){
                $query->where('year_id',$year_id);
            }); 
            
        }else{

            $years = Year::where('state',1)->get()->pluck('id')->toArray();

            return Depotvente::query()
            ->latest('created_at')
            ->where('status',0)
            ->with('farmer','agribusiness','purchase')
            ->where('agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
            ->whereHas('purchase', function($query)use($years){
                $query->whereIn('year_id',$years);
            }); 
        
        }
            

    }

    public function render()
    {
        return view('livewire.depot-vente.depot-vente-excel');
    }
}
