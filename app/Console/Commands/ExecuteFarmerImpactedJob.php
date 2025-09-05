<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Year;
use App\Models\Farmer;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Console\Command;

class ExecuteFarmerImpactedJob extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:farmer-impacted
                            {user_id : ID de l\'utilisateur}
                            {year_id : ID de l\'année}
                            {filename : Nom du fichier}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Exécute le job d\'export Excel des agriculteurs impactés';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $userId = $this->argument('user_id');

        $yearId = $this->argument('year_id');

        // Exécution directe du code du job
        $this->executeFarmerImpactedCode($userId, $yearId);
    }


    private function executeFarmerImpactedCode($userId, $yearId)
    {
        // Copie du code de la méthode handle() du job
        $queryFarmer = $this->query($userId, $yearId);
        $user = User::find($userId);
        $data = [];

        foreach ($queryFarmer->get() as $row) {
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
                    'Coopérative' => $row->agribusiness && $row->agribusiness->cooperative ? $row->agribusiness->cooperative->name : 'N/A',
                ];
            }
        }

        // Génération du fichier Excel
        //$filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        // Affichage des résultats avec dd()
        dd($data);

        // Si vous voulez aussi envoyer l'email, décommentez cette ligne:
        // $this->sendEmail($filePath, $filename . '.xlsx', $email);
    }

    public function query($userId, $yearId): Builder
    {
        $user = User::find($userId);
        $year = Year::find($yearId);
        $startDate = $year->year_start_at;
        $endDate = date('Y-m-d');

        $farmerSubquery = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->select('farmer_id')
            ->distinct();

        $baseQuery = Farmer::query()
            ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
            ->whereIn('farmers.id', $farmerSubquery)
            ->select([
                'farmers.*',
                'delegations.delegation_name as delegation_name'
            ]);

        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }

        return $baseQuery;
    }
}
