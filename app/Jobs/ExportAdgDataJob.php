<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

class ExportAdgDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $userId;
    public $queryAdg;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAdg, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryAdg = $queryAdg;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryAdg['userId'] ?? null;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        
        $adgQuery = $this->query();
        
        // Filtre par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($this->startDate ?: null, $this->endDate ?: null)->appliquerA($adgQuery, 'created_at');

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $adgQuery->lazy(500)->each(function ($row) use (&$data) {
            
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
            } else {
                
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);
            
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
            }
            $data[] = [
                "Matricule" => $row->reference,
                'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contact' => $numeroTelephoneFormate
            ];
        });

        if (empty($data)) {
            $data[] = [
                "Matricule" => '',
                'Nom & Prénoms' => '',
                'Contact' => ''
            ];
        }


        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SNT | Extraction en excel Cooperative')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });

    }

    public function query(): Builder
    {
        $user = User::find($this->userId);
        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG"){
            return User::query()
            ->where('agribusiness_id', '=', $user->agribusiness_id)
            //->retrievingByType()
            ->where('type', '=', 'ADG');
        }

        if($user->type=="DELEGATION"){
            return User::query()
            ->with('agribusiness')
            ->whereHas('agribusiness', function ($query) use($user) {
                $query->where('delegation_id', '=', $user->delegation_id);
            })
            ->where('type', '=', 'ADG');
        }

        if($user->type=="CONSEIL" || $user->type=="AUTRES"){
            return User::query()
            ->where('type', '=', 'ADG');
        }
        
    }
}