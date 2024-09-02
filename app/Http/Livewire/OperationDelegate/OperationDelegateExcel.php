<?php

namespace App\Http\Livewire\OperationDelegate;

use Livewire\Component;
use App\Jobs\ExportExcelJob;
use App\Models\OperationsDelegate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;


class OperationDelegateExcel extends Component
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
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-des-opérations-débit-crédit-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-des-opérations-débit-crédit-'.date('d-m-Y-H-i-s').'.xlsx');
    }


    public function getDataForExcel(){
        $data = [];
        
        if($this->query()->get()->count()>0){
            foreach ($this->query()->get() as $row) {
                $data[]= [
                    'Libellé'=>$row->libelle,
                    'Initiateur'=>$row->initiator->lastname.' '.$row->initiator->firstname,
                    'Délégué'=>$row->delegue->firstname.'  '.$row->delegue->lastname,
                    'Montant (FCFA)'=>$row->amount,
                    'Date du rechargement'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
                  ];
               }
        }else{
            $data[]= [
                'Libellé'=>'',
                'Initiateur'=>'',
                'Délégué'=>'',
                'Montant (FCFA)'=>'',
                'Date du rechargement'=>'',
              ];
        }
        return $data;
    }

    public function query():Builder{
        
            $query =  OperationsDelegate::query()
                    ->orderBy('created_at','DESC')
                    ->with('initiator','delegue')
                    ->whereHas('initiator',function($query){
                    $query->where('agribusiness_id','=', auth()->user()->agribusiness_id);
                    });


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
        return view('livewire.operation-delegate.operation-delegate-excel');
    }
}
