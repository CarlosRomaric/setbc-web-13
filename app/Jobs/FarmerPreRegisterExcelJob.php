<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Farmer;
use App\Models\FarmerSync;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class FarmerPreRegisterExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $email, $userId;
    public $year;
    public $filename;
    public $queryFarmerPreRegister;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryFarmerPreRegister, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryFarmerPreRegister = $queryFarmerPreRegister;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryFarmerPreRegister['userId'] ?? null;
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
            $farmerQuery->where('created_at', '>=', $this->startDate . ' 00:00:00');
        }
        
        if ($this->endDate) {
            $farmerQuery->where('created_at', '<=', $this->endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $farmerQuery->with(['agribusiness', 'agribusiness.delegation'])->lazy(500)->each(function ($row) use (&$data) {
            $lastSync = FarmerSync::where('farmer_id', $row->id)->latest()->first();
            $user = User::find($this->userId);
            
            if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Numéro de pièce d\'identité' => $row->numPieceIdentite,
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Téléphone' => implode(' ', str_split($row->phone, 2)) ?? 'N/A',
                    'Téléphone Secondaire' => implode(' ', str_split($row->other_phone, 2)) ?? 'N/A',
                    'Email' => $row->email,
                    'Lieu de résidence' => $row->residence ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Departement' => $row->departement ?? 'N/A',
                    'Délégué' => $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A',

                ];
            } else {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Numéro de pièce d\'identité' => $row->numPieceIdentite,
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Téléphone' => implode(' ', str_split($row->phone, 2)) ?? 'N/A',
                    'Téléphone Secondaire' => implode(' ', str_split($row->other_phone, 2)) ?? 'N/A',
                    'Email' => $row->email,
                    'Lieu de résidence' => $row->residence ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Departement' => $row->departement ?? 'N/A',
                    'Délégué' => $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A',
                    'Coopérative' => $row->agribusiness->name ?? 'N/A',
                ];
            }
        });

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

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
        $baseQuery = Farmer::where('kyc', '=', '-2')
            ->with(['agribusiness'])
            ->select('farmers.*');

        // Appliquer les filtres en fonction du type d'utilisateur
        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }
        // Les types CONSEIL et AUTRES n'ont pas de restriction, on ne fait rien de plus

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