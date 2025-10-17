<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use App\Models\Farmer;
use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\SafeExportExcel;

use Illuminate\Contracts\Queue\ShouldBeUnique;

class FarmerImpactedExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $email, $userId, $yearId, $filename;
    public $queryFarmerImpacted;
    public $startDate;
    public $endDate;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryFarmerImpacted, $email, $yearId, $filename, $startDate = null, $endDate = null)
    {
        $this->queryFarmerImpacted = $queryFarmerImpacted;
        $this->email = $email;
        $this->yearId = $yearId;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryFarmerImpacted['userId'] ?? null;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        
        $farmerQuery = $this->query();
        
        // Filtre par date si les dates sont spécifiées
        if ($this->startDate) {
            $farmerQuery->where('farmers.created_at', '>=', $this->startDate . ' 00:00:00');
        }
        
        if ($this->endDate) {
            $farmerQuery->where('farmers.created_at', '<=', $this->endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $farmerQuery->with('agribusiness')->lazy(500)->each(function ($row) use (&$data) {
            $user = User::find($this->userId);

            if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Numéro de pièce d\'identité' => $row->numPieceIdentite ?? 'N/A',
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Téléphone' => implode(' ', str_split($row->phone, 2)) ?? 'N/A',
                    'Téléphone Secondaire' => implode(' ', str_split($row->other_phone, 2)) ?? 'N/A',
                    'Email' => $row->email ?? 'N/A',
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Département' => $row->departement ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Résidence' => $row->residence ?? 'N/A',
                    'Délégation' => $row->delegation_name ?? 'N/A',

                ];
            } else {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Téléphone' => implode(' ', str_split($row->phone, 2)) ?? 'N/A',
                    'Téléphone Secondaire' => implode(' ', str_split($row->other_phone, 2)) ?? 'N/A',
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Email' => $row->email ?? 'N/A',
                    'Département' => $row->departement ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Résidence' => $row->residence ?? 'N/A',
                    'Délégation' => $row->delegation_name ?? 'N/A',
                    'Coopérative' => $row->agribusiness && $row->agribusiness->name ? $row->agribusiness->name : 'N/A',
                ];
            }
        });

        if (empty($data)) {
            // S'il n'y a pas de données, envoyer un email d'information
            Mail::raw('Aucun producteur impacté n’a été trouvé pour les critères sélectionnés.', function ($message) {
                $message->to($this->email)
                    ->subject('SETBC | Aucune donnée à exporter');
            });
            return; // Arrêter l'exécution du job
        }

        $filePath =  Excel::raw(new SafeExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SETBC | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

    public function query(): Builder
    {
        $user = User::find($this->userId);
        $year = Year::find($this->yearId);
        $startDate = $year->year_start_at;
        $endDate = date('Y-m-d');

        $farmerSubquery = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->select('farmer_id')
            ->distinct();

        $baseQuery = Farmer::query()
            ->with('agribusiness')
            ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
            ->whereIn('farmers.id', $farmerSubquery)
            ->select([
                'farmers.*',
                'delegations.delegation_name as delegation_name'
            ])->orderBy('farmers.created_at', 'desc');

        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }

        return $baseQuery;
    }

    private function sendEmail($filePath, $filename)
    {
        Mail::send([], [], function ($message) use ($filePath, $filename) {
            $message->to($this->email)
                ->subject('SETBC | Exportation en Excel')
                ->attachData($filePath, $filename, [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}