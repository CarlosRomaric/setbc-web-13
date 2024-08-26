<?php

namespace App\Http\Livewire\PaiementFailed;

use Livewire\Component;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Database\Eloquent\Builder;



class PaiementFailedExcel extends Component
{
    public $date_debut, $date_fin;
    public $selectedPayementMethod;

        public function __construct()
    {
        parent::__construct();
        $this->selectedPayementMethod = 'tout';
    }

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
        return Excel::download(new ExportExcel($data), 'document-paiement-attente-'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExport()
    {
        $data = [];
        if($this->query()->count()>0)
        {
        foreach ($this->query()->get() as $row) {
            if (isset($row->sender)) {
                $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage
                
                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);
    
                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);
    
                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
           }else {
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);
               
                 // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
           }
            
            if($row->status == 'IMPAYE'){
                $status = 'EN COURS';
            }else{
                $status = 'PAYE';
            }

            $data[] = [
                //'Date' => date_format_fr($row->created_at),  
                'Date' => date('d-m-Y H:i:s', strtotime($row->created_at)),  
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type.' '.$status,
                'Expéditeur' => $numeroTelephoneFormate,
                'Destinataire'=>$numeroTelephoneFormate,
                'Montant (XOF)'=>format_amount($row->amount),
                'Effectué par'=>$row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }
       
           
        }else{
            $data[] = [
                'Date' => '',  
                'Reference' => '',
                'Mode de paiement' => '',
                'Expéditeur' => '',
                'Destinataire'=>'',
                'Montant (XOF)'=>'',
                'Effectué par'=>'',
            ];

           
        }

       

        return $data;
       
    }

    public function getStatus($value){
        $this->selectedPayementMethod = $value;
        //dd($this->selectedStatus);
    }

    public function query(): Builder
    {
        // $startDate = $this->getFilter('start_date'); // Récupérer la date de début depuis votre filtre
        // $endDate = $this->getFilter('end_date');
        // $searchType = $this->getFilter('type');
        $query = PaiementFailed::query()
                    ->where('status','IMPAYE')
                    
                    ->orderByDesc('created_at')
                    ->with('user')
                    // ->when($this->getFilter('search'), function($query, $search){
                    //     $query->where('reference','like','%'.$search.'%')
                    //            ->orWhereHas('user',function($userquery) use ($search){
                    //         $userquery->where('firstname','like','%'.$search.'%');
                    //         $userquery->orWhere('lastname','like','%'.$search.'%');
                    //     })
                    //     ->orWhere('sender','like','%'.$search.'%')
                    //     ->orWhere('receiver','like','%'.$search.'%')
                    //     ->orWhere('amount','like','%'.$search.'%');
                       
                    // })
                    // ->when($startDate && $endDate, function($query) use ($startDate, $endDate){
                    //     // Filtrer par plage de dates
                    //     $query->whereBetween('created_at', [
                    //         Carbon::parse($startDate)->startOfDay(),
                    //         Carbon::parse($endDate)->endOfDay(),
                    //     ]);
                    // })
                    ->fromAgribusinessAndBuyer();

                    if ($this->date_debut && $this->date_fin) {
                        $query->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
                    } elseif ($this->date_debut) {
                        $query->where('created_at', '>=', $this->date_debut);
                    } elseif ($this->date_fin) {
                        $query->where('created_at', '<=', $this->date_fin);
                    }
 
                    if($this->selectedPayementMethod !=='tout'){
                        if($this->selectedPayementMethod == 'en ligne'){
                          $query->where('type','ONLINE');
                        }else{
                          $query->where('type','OFFLINE');
                        }
                      }
       
 
        return $query;
    }

    public function render()
    {
        return view('livewire.paiement-failed.paiement-failed-excel');
    }
}
