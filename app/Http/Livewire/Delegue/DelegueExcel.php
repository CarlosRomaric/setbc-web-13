<?php

namespace App\Http\Livewire\Delegue;

use App\Models\User;
use App\Models\Year;
use Livewire\Component;
use App\Models\Speculation;
use App\Jobs\ExportExcelJob;
use Maatwebsite\Excel\Facades\Excel;
use App\Jobs\ExportExcel\DelegueExcelJob;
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

        $data = DelegueExcelJob::dispatch($this->query()->get(), $this->date_debut, $this->date_fin, $this->year, auth()->user(), session()->get('year_id'));

        //dd($data);
        
        if(auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" || auth()->user()->type=="DEVELOPER" || auth()->user()->type=="AUTRES")
        {
            ExportExcelJob::dispatch($data, 'c.nguetta@panelys.com', 'document-liste-des-délégués-'.date('d-m-Y-H-m'));
            session()->flash('message', 'Votre exportation est en cours. Vous recevrez un email une fois le fichier prêt.');
            $this->date_debut = '';
            $this->date_fin = '';
        }else{
            return Excel::download(new ExportExcel($data), 'document-liste-des-délégués-'.date('d-m-Y-H-i-s').'.xlsx');
            $this->date_debut = '';
            $this->date_fin = '';
        }

       
       
        //return Excel::download(new ExportExcel($data), 'document-liste-des-délégués-'.date('d-m-Y-H-i-s').'.xlsx');
    }

   
    public function getDataForExcel()
    {
        $data = [];
        $this->query()->chunk(100, function ($rows) use (&$data) {
            foreach ($rows as $row) {
                $commonData = [
                    'Matricule' => $row->reference,
                    'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                    'Contact' => $row->phone,
                    'Coopérative' => $row->agribusiness->sigle,
                ];

                if (auth()->user()->type == "CONSEIL" || auth()->user()->type == "DELEGATION" || auth()->user()->type == "DEVELOPER") {
                    $data[] = array_merge($commonData, [
                        'Qte achetée (Kg)' => $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + $purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0);
                        }, 0),
                    ]);
                } else {
                    $object_solde = $row->getSoldeByUser();
                    $solde = isset($object_solde->object) && count($object_solde->object) > 0 ? format_amount($object_solde->object[0]->balance) . ' FCFA' : '0';

                    $data[] = array_merge($commonData, [
                        'solde (FCFA)' => $solde,
                        'Qte achetée (Kg)' => $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + $purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0);
                        }, 0),
                    ]);
                }
            }
        });

        if (empty($data)) {
            $data[] = [
                'Matricule' => '',
                'Nom & Prénoms' => '',
                'Contact' => '',
                'Coopérative' => '',
                'solde (FCFA)' => '',
                'Qte achetée (Kg)' => ''
            ];
        }

        return $data;
    }

    public function query(): Builder
    {
        $this->year = session()->get('year_id') === 0 || is_null(session()->get('year_id'))
            ? Year::where('state', 1)->where('speculation_id', Speculation::where('speculation_name', 'Cacao')->first()->id)->first()
            : Year::find(session()->get('year_id'));

        $query = User::query()
            ->where('type', '=', 'DELEGUE')
            ->with('agribusiness')
            ->orderByDesc('created_at');

        if (auth()->user()->type === "DELEGATION" || auth()->user()->type === "CONSEIL" || auth()->user()->type === "AUTRES") {
            // Filtrage pour ces types d'utilisateurs
        } elseif (auth()->user()->type === "COOPERATIVE" || auth()->user()->type === "COOPERATIVE-SUPERVISEUR") {
            $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
        } else {
            // Autre logique si nécessaire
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
        return view('livewire.delegue.delegue-excel');
    }
}
