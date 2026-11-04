<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\User;
use App\Models\DelegueSave;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportDelegueSaveJobData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegueSave;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryDelegueSave, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryDelegueSave = $queryDelegueSave;
        $this->email = $email;
        $this->filename = $filename;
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
        $delegueSaveIds = $this->queryDelegueSave['ids'] ?? [];
        $search = $this->queryDelegueSave['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryDelegueSave['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryDelegueSave['end_date'] ?? null;
        $userId = $this->queryDelegueSave['userId'] ?? null;

        // Récupérer l'utilisateur pour les filtres
        $user = User::find($userId);

        // Construire la requête
        $query = DelegueSave::query()
            ->orderByDesc('created_at')
            ->where('status', '<>', 2);

        if (!empty($delegueSaveIds)) {
            $query->whereIn('id', $delegueSaveIds);
        }

        if ($search) {
            $query->where(function ($subquery) use ($search) {
                $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                    ->where('reference', 'like', '%' . $search . '%')
                    ->orWhere('lastname', 'like', '%' . $search . '%')
                    ->orWhere('firstname', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')
                    ->orWhere('phone', 'like', '%' . $search . '%')
                    ->orWhere('created_at', 'like', '%' . $search . '%');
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

        // Filtrer selon le type d'utilisateur
        if ($user && ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR")) {
            $query->where('agribusiness_id', '=', $user->agribusiness_id);
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            if ($row->status == 0):
                $status = 'En attente de validation CCC';
            elseif ($row->status == 1):
                $status = User::existeAvecUsernamePanelys($row->username, 'DELEGUE') ? "Délégué créé" : "Validation PUSH en attente";
            elseif ($row->status == 3):
                $status = 'Création de compte refusé';
            endif;
            $data[] = [
                'Matricule' => '' . $row->reference . '',
                'Nom et Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contact' => $row->phone,
                'Statut' => $status,
                'Date de creation' => date('d/m/Y', strtotime($row->created_at)),
                'Heure de creation' => date('H:i:s', strtotime($row->created_at)),
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Matricule' => '',
                'Nom et Prénoms' => '',
                'Contact' => '',
                'Statut' => '',
                'Date de creation' => '',
                'Heure de creation' => '',
            ];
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


    public function query(): Builder
    {
        $user = User::where('id',$this->userId)->first();
        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR"){

            return DelegueSave::query()
                ->where('agribusiness_id', '=', $user->agribusiness_id)
                ->where('status', '<>', 2)
                ->orderByDesc('created_at');

        }else{

            return DelegueSave::query()
                ->where('status', '<>', 2)
                ->orderByDesc('created_at');

        }
    }
}
