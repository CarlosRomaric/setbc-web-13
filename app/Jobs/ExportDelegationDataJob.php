<?php

namespace App\Jobs;

use App\Models\Delegation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportDelegationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegation;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryDelegation, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryDelegation = $queryDelegation;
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
        $delegationIds = $this->queryDelegation['ids'] ?? [];
        $search = $this->queryDelegation['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryDelegation['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryDelegation['end_date'] ?? null;

        // Construire la requête
        $query = Delegation::query()
            ->orderByDesc('delegation_name');
        
        if (!empty($delegationIds)) {
            $query->whereIn('id', $delegationIds);
        }
        
        if ($search) {
            $query->where('delegation_name', 'like', '%' . $search . '%')
                ->orWhere('manager_firstname', 'like', '%' . $search . '%')
                ->orWhere('manager_lastname', 'like', '%' . $search . '%')
                ->orWhere('manager_phone', 'like', '%' . $search . '%');
        }

        // Filtrer par date si les dates sont spécifiées
        if ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }
        
        if ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $numeroTelephone = $row->manager_phone;
            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
           
             // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $data[] = [
                'Délégation' => $row->delegation_name,
                'Nom responsable' => $row->manager_lastname,
                'Prenom(s) responsable' => $row->manager_firstname,
                'Contact du responsable' => $numeroTelephoneFormate,
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Délégation' => '',
                'Nom responsable' => '',
                'Prenom(s) responsable' => '',
                'Contact du responsable' => '',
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

    public function query():Builder
    {
        return Delegation::query()
        ->orderByDesc('delegation_name');
    }
}
