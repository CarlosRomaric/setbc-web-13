<?php

namespace App\Http\Livewire\PaiementFailed;

use App\Models\PaiementFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Http\Livewire\ExportExcel\PaiementFailedExcel;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Carbon\Carbon;

class PaiementFailedTable extends DataTableComponent
{
    use LivewireAlert;

    public $selectedPayementMethod;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus'
    ];

    public array $sortNames = [
        'created_at' => 'Date',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->selectedPayementMethod = 'tout';
    }

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
    ];

    protected string $tableName = 'paiement_failed';

    public function exportSelected()
    {
        $data = $this->getDataForExport();

        //return Excel::download(new PaiementFailedExcel($data), 'document-paiement-attente'.date('d-m-Y-H-m').'.xlsx');
        return Excel::download(new ExportExcel($data), 'document-paiement-attente'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExport()
    {
        $data = [];
        
        foreach ($this->query()->get() as $row) {
            if (isset($row->sender) || isset($row->sender)) {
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
                'Date' => date_format_fr($row->created_at),  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type.' '.$status,
                'Expéditeur' => $numeroTelephoneFormate,
                'Destinataire'=>$numeroTelephoneFormate,
                'Montant (XOF)'=>format_amount($row->amount),
                'Effectué par'=>$row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }
        
        return $data;
    }

    public function getStatus($value){
        $this->selectedPayementMethod = $value;
        //dd($this->selectedStatus);
    }

    public function destroySelected()
    {
        if ($this->selectedKeys() < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

        } else {
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        if (auth()->user()->type=="AUTRES") {
            return [
                Column::make('Date')
                   ->format(function($value, $column, $row) {
                       return date('d-m-Y H:i:s', strtotime($row->created_at)); 
                   }),
               Column::make('Reference', 'reference'),
               Column::make('Mode de paiement', 'type')
                  ->format(function($value, $column, $row) {
                      return view('backend.paiement-failed.payment-type', compact('row'));
                  }),
               Column::make('Numero Delegue', 'sender')
                ->format(function ($value, $column, $row) {
                   
                    $numeroTelephone =  $row->sender; 
                    if (substr($numeroTelephone, 0, 3) === "225") {
                        $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                    }

                    $groupes = str_split($numeroTelephone, 2);
                        // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);

                    return $numeroTelephoneFormate;
                })->addClass('text-red-500'),

               Column::make('Numéro Producteur', 'receiver')
                ->format(function ($value, $column, $row) {
                    $numeroTelephone =  $row->receiver; 
                    if (substr($numeroTelephone, 0, 3) === "225") {
                        $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                    }

                    $groupes = str_split($numeroTelephone, 2);
                        // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);

                    return $numeroTelephoneFormate;
                }),
               Column::make('Montant (FCFA)')
                   ->format(function($value, $column, $row) {
                       return format_amount($row->amount); 
                   }),
               Column::make('Effectué par:')
                   ->format(function($value, $column, $row) {
                       return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                   }),
               
               Column::make('Actions', 'id')
                   ->format(function($value, $column, $row) {
                       $nameOne = "Raison";
                       return view('backend.paiement-failed.actions', compact('nameOne', 'row'));
                   })
           ];
        }else {
            return [
                Column::make('Date')
                   ->format(function($value, $column, $row) {
                    return date('d-m-Y H:i:s', strtotime($row->created_at)); 
                   }),
               Column::make('Reference', 'reference')
               ->format(function($value, $column, $row){
               
                    return $row->reference; 
                }),
               Column::make('Mode de paiement', 'type')
                  ->format(function($value, $column, $row) {
                      return view('backend.paiement-failed.payment-type', compact('row'));
                  }),
               
               Column::make('Numero Delegue', 'sender')
                ->format(function ($value, $column, $row) {
                   
                    $numeroTelephone =  $row->sender; 
                    if (substr($numeroTelephone, 0, 3) === "225") {
                        $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                    }

                    $groupes = str_split($numeroTelephone, 2);
                        // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);

                    return $numeroTelephoneFormate;
                }),
             
               Column::make('Numero Producteur', 'receiver')
                ->format(function ($value, $column, $row) {
                    
                    $numeroTelephone =  $row->receiver; 
                    if (substr($numeroTelephone, 0, 3) === "225") {
                        $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                    }

                    $groupes = str_split($numeroTelephone, 2);
                        // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);

                    return $numeroTelephoneFormate;
                }),
               Column::make('Montant (FCFA)')
                   ->format(function($value, $column, $row) {
                       return format_amount($row->amount); 
                   }),
               Column::make('Effectué par:')
                   ->format(function($value, $column, $row) {
                       
                       return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                   }),
               
              
           ];
        }
       
    }

    public function query(): Builder
    {
        $startDate = $this->getFilter('start_date'); // Récupérer la date de début depuis votre filtre
        $endDate = $this->getFilter('end_date'); 
        $searchType = $this->getFilter('type');
        $query = PaiementFailed::query()
        			->where('status','IMPAYE')
        			->orderByDesc('created_at')
                    ->with('user')
                    ->when($this->getFilter('search'), function($query, $search){
                        $query->where('reference','like','%'.$search.'%')
                               ->orWhereHas('user',function($userquery) use ($search){
                            $userquery->where('firstname','like','%'.$search.'%');
                            $userquery->orWhere('lastname','like','%'.$search.'%');
                        })
                        ->orWhere('sender','like','%'.$search.'%')
                        ->orWhere('receiver','like','%'.$search.'%')
                        ->orWhere('amount','like','%'.$search.'%');
                        // ->orWhere(function($query) use ($search){
                        //     if (strcasecmp($search, 'EN LIGNE') === 0) {
                        //         $query->whereRaw("LOWER(type) LIKE '%ONLINE%'");
                        //     }
                        // })
                        // ->orWhere(function($query) use ($search){
                        //     if (strcasecmp($search, 'HORS LIGNE') === 0) {
                        //         $query->whereRaw("LOWER(type) LIKE '%OFFLINE%'");
                        //     }
                        // })->orWhere('created_at','like','%'.$search.'%');
                    })
                    ->when($startDate && $endDate, function($query) use ($startDate, $endDate){
                        // Filtrer par plage de dates
                        $query->whereBetween('created_at', [
                            Carbon::parse($startDate)->startOfDay(),
                            Carbon::parse($endDate)->endOfDay(),
                        ]);
                    })
                    ->fromAgribusinessAndBuyer();

                    if($this->selectedPayementMethod !=='tout'){
                        if($this->selectedPayementMethod == 'en ligne'){
                          $query->where('type','ONLINE');
                        }else{
                          $query->where('type','OFFLINE');
                        }
                      }
        

        return $query;
       
    }
}
