<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Stock;
use App\Models\Agribusiness;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class ExportAgribusinessDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAgribusiness;
    public $email;
    public $filename;
    public $userId; 
    public $delegationCoop;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename, $delegationCoop)
    {
        $this->userId = $userId;
        $this->email = $email;
        $this->filename = $filename;
        $this->delegationCoop = $delegationCoop;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = []; // Initialise un tableau pour stocker les données exportées
    
        $this->query()->chunk(1000, function ($agribusinesses) use (&$data) {
            foreach ($agribusinesses as $row) {
                if (isset($row->sender)) {
                    $numeroTelephone = $row->sender; // Numéro de téléphone sans formatage
                    
                    // Extraire les 3 premiers chiffres
                    $firstThreeDigits = substr($numeroTelephone, 0, 3);
    
                    // Extraire les chiffres restants
                    $remainingDigits = substr($numeroTelephone, 3);
    
                    // Diviser la chaîne de caractères en groupes de trois chiffres
                    $groupes = str_split($remainingDigits, 2);
    
                    // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
                } else {
                    $numeroTelephone = $row->phone;
                    // Diviser la chaîne de caractères en groupes de deux chiffres
                    $groupes = str_split($numeroTelephone, 2);
    
                    // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);
                }
                $data[] = [
                    'Identifiant' => $row->reference,
                    'Sigle' => $row->sigle,
                    'Nom Coopérative' => $row->name,
                    'Delegation régionale' => $row->delegation->delegation_name,
                    'Département' => $row->departement,
                    'Contact' => $numeroTelephoneFormate,
                    'Qté en stock (Kg)' => ''.format_amount(Stock::agribusinessVerifiedStockQuery($row->id)).'',
                    'Qté achetée (Kg)' => ''.format_amount(Agribusiness::agribusinessBuyQuery($row->id)).' ',
                ];
            }
        });
    
        // Si aucune donnée n'est trouvée, ajouter une ligne vide
        if (empty($data)) {
            $data[] = [
                'Identifiant' => '',
                'Sigle' => '',
                'Nom Coopérative' => '',
                'Delegation régionale' => '',
                'Département' => '',
                'Contact' => '',
                'Qté en stock (Kg)' => '',
                'Qté achetée (Kg)' => '',
            ];
        }
    
        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);
    
        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SETBC | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }
    

    public function query(): Builder
    {
        $user = User::find($this->userId);
    
        $query = Agribusiness::query()->with(['delegation', 'users'])->orderBy('created_at', 'desc');

        if($user->type == "CONSEIL" ){
            if(!empty($this->delegationCoop)){
                $query->where('delegation_id', '=', $this->delegationCoop);
            }
        }
        
        if ($user->type == "DELEGATION") {
            if(!empty($this->delegationCoop)){
                $query->where('delegation_id', '=', $this->delegationCoop);
            }else{
                $query->where('delegation_id', '=', $user->delegation_id);
            }
           
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $query->where('id', '=', $user->agribusiness_id);
        }
    
        return $query; // Obtenir 1000 résultats par page
    }

}
