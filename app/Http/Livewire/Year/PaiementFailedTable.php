<?php

namespace App\Http\Livewire\Year;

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
    public $year;

    public $selectedPayementMethod;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus'
    ];

    public array $sortNames = [
        'created_at' => 'Date',
    ];

    /**
     * ⚠️ L'IDENTIFIANT LIVEWIRE EST TRANSMIS AU PARENT.
     *
     * Livewire construit chaque composant avec son identifiant : new Table($id).
     * Ce constructeur appelait le constructeur parent SANS le transmettre : le
     * parent en tirait un nouveau au hasard à chaque requête, et le composant
     * changeait d'identité d'un clic à l'autre.
     */
    public function __construct($id = null)
    {
        parent::__construct($id);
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
                'Date' => date_format_fr($row->created_at),  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type.' '.$status,
                'Expéditeur' => $numeroTelephoneFormate,
                'Destinataire'=>$numeroTelephoneFormate,
                'Montant (XOF)'=>format_amount($row->amount),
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
                       // Mise en forme commune a toute l'application : la date,
                       // puis l'heure en dessous. Voir format_date_two_lines()
                       // dans app/Utilities/helpers.php.
                       return format_date_two_lines($row->created_at);
                   })
                   ->asHtml(),
               Column::make('Reference', 'reference'),
               Column::make('Mode de paiement', 'type')
                  ->format(function($value, $column, $row) {
                      return view('backend.paiement-failed.payment-type', compact('row'));
                  }),
               Column::make('Délégué/Contact', 'sender')
                ->format(function ($value, $column, $row) {
                    // Le numéro affiché est « sender » — celui réellement composé
                    // lors du paiement raté — et NON celui de la fiche du délégué.
                    // Quand les deux diffèrent, c'est souvent l'explication de
                    // l'échec : afficher celui de la fiche la masquerait.
                    return format_person_contact($row->user, 'text-red-500', $row->sender);
                })
                ->asHtml(),

               Column::make('Producteur/Contact', 'receiver')
                ->format(function ($value, $column, $row) {
                    // La relation « farmer » se fait PAR le numéro (receiver ->
                    // farmers.phone). Un numéro qui ne correspond à aucune fiche
                    // s'affiche donc seul, sans nom — c'est un cas normal ici,
                    // pas une anomalie.
                    return format_person_contact($row->farmer, 'text-gray-600', $row->receiver);
                })
                ->asHtml(),
               Column::make('Montant (FCFA)')
                   ->format(function($value, $column, $row) {
                       return format_amount($row->amount); 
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
                       // Mise en forme commune a toute l'application : la date,
                       // puis l'heure en dessous. Voir format_date_two_lines()
                       // dans app/Utilities/helpers.php.
                       return format_date_two_lines($row->created_at);
                   })
                   ->asHtml(),
               Column::make('Reference', 'reference')
               ->format(function($value, $column, $row){
               
                    return $row->reference; 
                }),
               
               Column::make('Mode de paiement', 'type')
                  ->format(function($value, $column, $row) {
                      return view('backend.paiement-failed.payment-type', compact('row'));
                  }),
               
               Column::make('Délégué/Contact', 'sender')
                ->format(function ($value, $column, $row) {
                    // Le numéro affiché est « sender » — celui réellement composé
                    // lors du paiement raté — et NON celui de la fiche du délégué.
                    // Quand les deux diffèrent, c'est souvent l'explication de
                    // l'échec : afficher celui de la fiche la masquerait.
                    return format_person_contact($row->user, 'text-red-500', $row->sender);
                })
                ->asHtml(),
             
               Column::make('Producteur/Contact', 'receiver')
                ->format(function ($value, $column, $row) {
                    // La relation « farmer » se fait PAR le numéro (receiver ->
                    // farmers.phone). Un numéro qui ne correspond à aucune fiche
                    // s'affiche donc seul, sans nom — c'est un cas normal ici,
                    // pas une anomalie.
                    return format_person_contact($row->farmer, 'text-gray-600', $row->receiver);
                })
                ->asHtml(),
               Column::make('Montant (FCFA)')
                   ->format(function($value, $column, $row) {
                       return format_amount($row->amount); 
                   }),
               
              
           ];
        }
       
    }

    public function query(): Builder
    {
      
        $searchType = $this->getFilter('type');
        $user = auth()->user();

        $query = PaiementFailed::query()
                    ->where('status','IMPAYE')
                    ->with('purchase.user')
                    ->wherehas('purchase.user', function($q) use ($user){
                        $q->where('agribusiness_id','=',$user->agribusiness_id);
                    })
                    ->orderByDesc('created_at')
                    // « farmer » est prechargé parce que la colonne Producteur/Contact
                    // le lit pour chaque ligne. Sans cela : une requête par ligne
                    // affichée, soit vingt-cinq requêtes pour une page.
                    ->with('user', 'farmer')
                    ->when($this->getFilter('search'), function($query, $search){
                        $query->where('reference','like','%'.$search.'%')
                               ->orWhereHas('user',function($userquery) use ($search){
                            $userquery->where('firstname','like','%'.$search.'%');
                            $userquery->orWhere('lastname','like','%'.$search.'%');
                        })
                        ->orWhere('sender','like','%'.$search.'%')
                        ->orWhere('receiver','like','%'.$search.'%')
                        ->orWhere('amount','like','%'.$search.'%');
                       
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

