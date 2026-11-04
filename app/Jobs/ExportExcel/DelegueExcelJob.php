<?php

namespace App\Jobs\ExportExcel;

use App\Support\CampagnePeriode;
use App\Models\User;
use App\Models\Year;
use App\Models\Departement;
use App\Models\Speculation;
use App\Mail\ExcelExportMail;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class DelegueExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegue;
    public $email;
    public $filename;
    public $userId;
    public $yearId;
    public $year;
    public $startDate;
    public $endDate;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryDelegue, $email, $filename, $yearId, $startDate = null, $endDate = null)
    {
        $this->queryDelegue = $queryDelegue;
        $this->email = $email;
        $this->filename = $filename;
        $this->yearId = $yearId;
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
        $delegueIds = $this->queryDelegue['ids'] ?? [];
        $search = $this->queryDelegue['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryDelegue['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryDelegue['end_date'] ?? null;
        $userId = $this->queryDelegue['userId'] ?? $this->userId;

        // Récupérer l'utilisateur pour les permissions
        $user = User::find($userId);

        // Récupérer l'année
        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id'))) ? Year::enCours()->where('speculation_id', Speculation::where('speculation_name', 'Cacao')->first()->id)->first() : Year::find(session()->get('year_id'));

        // Construire la requête
        $query = User::query()
            ->where('type', '=', 'DELEGUE')
            ->where(function ($query) {
                $query->where('reference', 'not like', 'PA%')
                    ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
            })
            ->with('agribusiness')
            ->orderByDesc('created_at');

        if (!empty($delegueIds)) {
            $query->whereIn('id', $delegueIds);
        }

        if ($search) {
            $query->where(function ($subquery) use ($search) {
                $subquery->where('type', '=', 'DELEGUE');
                $subquery->where('reference', 'like', '%' . $search . '%');
                $subquery->orWhere('lastname', 'like', '%' . $search . '%');
                $subquery->orWhere('firstname', 'like', '%' . $search . '%');
                $subquery->orWhere('email', 'like', '%' . $search . '%');
                $subquery->orWhereHas('agribusiness', function ($query) use ($search) {
                    $query->where('sigle', 'like', '%' . $search . '%');
                });
                $subquery->orWhere('phone', 'like', '%' . $search . '%');
                $subquery->orWhere('username', 'like', '%' . $search . '%');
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
        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
            // Filtre déjà appliqué dans la requête de base
        } elseif ($user->type == "DELEGATION") {
            $delegation = $user->delegation->identifier;
            $departements = Departement::where('delegation_id', $delegation)->pluck('name');
            $query->whereIn('departement', $departements);
        } elseif ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR") {
            $query->where('agribusiness_id', '=', $user->agribusiness_id);
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            // Charger les achats avec les items pour éviter les requêtes N+1
            $purchases = $row->purchases()
                ->where('year_id', $this->year->id)
                ->with('purchaseItems:id,purchase_id,weight')
                ->get();

            $totalWeight = $purchases->sum(function ($purchase) {
                return $purchase->purchaseItems->sum('weight');
            });

            $data[] = [
                'Matricule' => $row->reference,
                'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contacts' => $row->phone,
                'Coopérative' => $row->agribusiness->sigle,
                'Qte achetée (Kg)' => $totalWeight,
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Matricule' => '',
                'Nom & Prénoms' => '',
                'Contacts' => '',
                'Coopérative' => '',
                'Qte achetée (Kg)' => '',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SNT | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }


    public function query(): Builder
    {

        Log::info('test');
        $user = User::find($this->userId);
        Log::info($this->userId);

        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id'))) ? Year::enCours()->where('speculation_id', Speculation::where('speculation_name', 'Cacao')->first()->id)->first() : Year::find(session()->get('year_id'));

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {

            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->where(function ($query) {
                    $query->where('reference', 'not like', 'PA%')
                        ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
                })
                ->with('agribusiness')
                ->orderByDesc('created_at');
        }
        if ($user->type == "DELEGATION") {

            $delegation = $user->delegation->identifier;

            $departements = Departement::where('delegation_id', $delegation)->pluck('name');
            $delegues = User::query()
                ->where('type', '=', 'DELEGUE')
                ->where(function ($query) {
                    $query->where('reference', 'not like', 'PA%')
                        ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
                })
                ->with('agribusiness')
                ->whereIn('departement', $departements)
                ->orderByDesc('created_at');

            return $delegues;
        }

        if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR") {
            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->where(function ($query) {
                    $query->where('reference', 'not like', 'PA%')
                        ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
                })
                ->with('agribusiness')
                ->where('agribusiness_id', '=', $user->agribusiness_id)
                ->orderByDesc('created_at');;
        }
    }
}
