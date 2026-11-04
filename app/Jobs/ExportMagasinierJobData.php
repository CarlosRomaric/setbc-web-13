<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class ExportMagasinierJobData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;


    public $email;
    public $filename;
    public $userId;
    public $queryMagasinier;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryMagasinier, $email, $filename, $startDate = null, $endDate = null)
    {
      $this->email = $email;
      $this->filename = $filename;
      $this->userId = $queryMagasinier['userId'] ?? null;
      $this->queryMagasinier = $queryMagasinier;
      $this->startDate = $startDate;
      $this->endDate = $endDate;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];

        // Récupérer les paramètres de la requête
        $magasinierIds = $this->queryMagasinier['ids'] ?? [];
        $search = $this->queryMagasinier['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryMagasinier['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryMagasinier['end_date'] ?? null;
        $userId = $this->queryMagasinier['userId'] ?? $this->userId;

        $user = User::where('id', $userId)->first();

        // Construire la requête
        $query = $this->buildQuery($user);

        if (!empty($magasinierIds)) {
            $query->whereIn('id', $magasinierIds);
        }

        if ($search) {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('reference', 'like', '%' . $search . '%')
                    ->orWhere('lastname', 'like', '%' . $search . '%')
                    ->orWhere('firstname', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')
                    ->orWhere('phone', 'like', '%' . $search . '%')
                    ->orWhere('username', 'like', '%' . $search . '%');
            });
        }

        // Filtrer par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($startDate ?: null, $endDate ?: null)->appliquerA($query, 'created_at');

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data, $user) {
            $numeroTelephone = $row->phone; // Numéro de téléphone sans formatage

            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
            
            // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $nomPrenoms = $row->lastname.' '.$row->firstname;

            if($row->type=="ACHETEUR" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type=="DELEGUE" || $row->type == "PISTEUR"){

                if($row->type=="ACHETEUR"){
                    $nomPrenoms += ' '.$numeroTelephoneFormate.' '.$row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "";
                }

                if($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR"){
                    $nomPrenoms +=' '.$numeroTelephoneFormate;
                }

                if($row->type == "PISTEUR"){
                    $nomPrenoms += ' '.$row->buyer->type;
                    $nomPrenoms +=' '.$row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname;
                }

            
            }

            if($user->type=="CONSEIL" || $user->type=="DELEGATION" || $user->type=="DEVELOPER"){

                $data[]=[
                    'Matricule'=>$row->reference,
                    'Nom et prénoms'=>$nomPrenoms,
                    'Coopérative'=>$row->agribusiness->sigle,
                    'Contact'=>$row->phone
                ];

            }else{

                $data[]=[
                    'Matricule'=>$row->reference,
                    'Nom et prénoms'=>$nomPrenoms,
                    'Contact'=>$row->phone
                ];

            }
        });

        if (empty($data)) {
            if($user->type=="CONSEIL" || $user->type=="DELEGATION" || $user->type=="DEVELOPER"){

                $data[]=[
                    'Matricule'=>'',
                    'Nom et prénoms'=>'',
                    'Coopérative'=>'',
                    'Contact'=>''
                ];

            }else{

                $data[]=[
                    'Matricule'=>'',
                    'Nom et prénoms'=>'',
                    'Contact'=>''
                ];

            }
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SNT | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }

    protected function buildQuery($user): Builder
    {
        Log::info($user->type);
        if($user->type=="DELEGATION"){
        
            return User::query()
                ->orderByDesc('created_at')
                ->where('type', '=', 'MAGASINIER')
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', '=', $user->delegation_id);
            });
        
        }


        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG"){
        
            return User::query()
                ->orderByDesc('created_at')
                ->where('type', '=', 'MAGASINIER')
                ->where('agribusiness_id','=',$user->agribusiness_id);
        
        }
            if($user->type=="CONSEIL" || $user->type=="AUTRES"){
                
                return User::query()
                    ->with('agribusiness')
                    //->retrievingByType()
                    ->orderByDesc('created_at')
                    ->where('type', '=', 'MAGASINIER');
        }
       
    
        
    }
    
    public function query(): Builder
    {
        $userId = $this->queryMagasinier['userId'] ?? $this->userId;
        $user = User::where('id',$userId)->first();
        return $this->buildQuery($user);
    }
}