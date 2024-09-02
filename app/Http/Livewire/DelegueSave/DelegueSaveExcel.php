<?php

namespace App\Http\Livewire\DelegueSave;

use App\Models\User;
use Livewire\Component;
use App\Models\DelegueSave;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportExcelJob;


class DelegueSaveExcel extends Component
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
        $data = $this->getForDataExcel();
        ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-des-délégués-en-attente-'.date('d-m-Y-H-m'));
        $this->date_debut = '';
        $this->date_fin = '';
        session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
        //return Excel::download(new ExportExcel($data), 'document-liste-des-délégués-en-attente-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getForDataExcel(){
        $data = [];
        if($this->query()->get()->count()>0){
            foreach ($this->query()->get() as $row) {
                if($row->status==0):
                    $status = 'En attente de validation CCC';
                elseif($row->status==1):
                    $status = User::where('username_panelys', '=', $row->username)->count()==1 ? "Délégué créé" : "Validation PUSH en attente";
                elseif($row->status==3):
                    $satus = 'Création de compte refusé';
                endif;
                $data[]=[
                    'Matricule'=>''.$row->reference.'',
                    'Nom et Prénoms'=>$row->lastname.' '.$row->firstname,
                    'Contact'=>$row->phone,
                    'statut'=>$status,
                    'Date de creation'=>date('Y-m-d', strtotime($row->created_at)),
                ];
            }
        }else{
            $data[]= [
                'Matricule'=>'',
                    'Nom et Prénoms'=>'',
                    'Contact'=>'',
                    'statut'=>'',
                    'Date de creation'=>'',
              ];
        }
        return $data;
    }

    public function query(): Builder
    {

    	if(auth()->user()->type=="COOPERATIVE" || auth()->user()->type=="COOPERATIVE-SUPERVISEUR"){

           
            $query = DelegueSave::query()
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                ->where('status', '<>', 2)
                ->orderByDesc('created_at');

                    if ($this->date_debut && $this->date_fin) {
                        $query->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
                    } elseif ($this->date_debut) {
                        $query->where('created_at', '>=', $this->date_debut);
                    } elseif ($this->date_fin) {
                        $query->where('created_at', '<=', $this->date_fin);
                    }

            return $query;
                
        }else{
            $query = DelegueSave::query()
                ->where('status', '<>', 2)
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

       
    }

    public function render()
    {
        return view('livewire.delegue-save.delegue-save-excel');
    }
}
