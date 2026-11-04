<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\Alert;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportAlertDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAlert;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAlert, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryAlert = $queryAlert;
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
        $startDate = $this->startDate ?? $this->queryAlert['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryAlert['end_date'] ?? null;

        // Récupérer l'utilisateur pour le filtre
        $user = \App\Models\User::find($this->queryAlert['userId']);

        // Construire la requête
        $query = Alert::query()
            ->with(['order.user.agribusiness'])
            ->whereHas('order.user', function ($subQuery) use ($user) {
                $subQuery->where('agribusiness_id', $user->agribusiness_id);
            });

        // Filtrer par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($startDate ?: null, $endDate ?: null)->appliquerA($query, 'created_at');

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $state = $row->state == 0 ? 'En attente' : 'Validée';
            $state = $row->state == 3 ? 'Refusée' : $state;

            $data[] = [
                'Coopérative/Acheteur' => $row->order->user->agribusiness->name ?? $row->order->user->buyer->name ?? $row->order->user->buyer->firstname . ' ' . $row->order->user->buyer->lastname,
                'Message' => $row->message,
                'statut' => $state,
                'Date de commande' => date('d-m-Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at))
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Coopérative/Acheteur' => '',
                'Message' => '',
                'statut' => '',
                'Date de commande' => '',
                'Heure' => ''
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
}
