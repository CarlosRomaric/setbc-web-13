<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\Certification;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Mail;

class ExportCertificationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryCertification;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryCertification, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryCertification = $queryCertification;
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
        $certificationIds = $this->queryCertification['ids'] ?? [];
        $search = $this->queryCertification['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryCertification['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryCertification['end_date'] ?? null;

        // Construire la requête
        $query = Certification::query()
            ->with('speculation')
            ->orderByDesc('name');
        
        if (!empty($certificationIds)) {
            $query->whereIn('id', $certificationIds);
        }
        
        if ($search) {
            $query->where('name', 'like', '%' . $search . '%')
                ->orWhere('code', 'like', '%' . $search . '%')
                ->orWhereHas('speculation', function ($q) use ($search) {
                    $q->where('speculation_name', 'like', '%' . $search . '%');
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
        $query->lazy(500)->each(function ($row) use (&$data) {
            $data[] = [
                'Nom' => $row->name,
                'Code' => $row->code,
                'Spéculation' => $row->speculation ? $row->speculation->speculation_name : "",
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Nom' => '',
                'Code' => '',
                'Spéculation' => '',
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
