<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class ExportAgribusinessSignDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAgribusinessSign;
    public $email;
    public $filename;
    public $userId;
    public $startDate;
    public $endDate;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAgribusinessSign, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryAgribusinessSign = $queryAgribusinessSign;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryAgribusinessSign['userId'] ?? null;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = []; // Initialise un tableau pour stocker les données exportées

        $agribusinessSignQuery = $this->query();

        // Filtre par date si les dates sont spécifiées
        if ($this->startDate) {
            $agribusinessSignQuery->where('created_at', '>=', $this->startDate . ' 00:00:00');
        }

        if ($this->endDate) {
            $agribusinessSignQuery->where('created_at', '<=', $this->endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $agribusinessSignQuery->lazy(500)->each(function ($row) use (&$data) {
            $checkAgribusiness = Agribusiness::where('reference', $row->matricule)
                ->first();
            $status = '';
            if (isset($checkAgribusiness)) {
                $status = 'Compte validé';
            } else {
                $status = 'Compte en Attente';
            }

                $data[] = [
                    'Matricule' => $row->matricule,
                    'Nom Commerciale' => $row->name,
                    'Manager' => $row->managerfistname . ' ' . $row->managerlastname,
                    'Contact' => $this->formatePhoneNumber($row->phone),
                    'Status' => $status
                ];
        });

        // Si aucune donnée n'est trouvée, ajouter une ligne vide
        if (empty($data)) {
            $data[] = [
                'Matricule' => '',
                'Nom Commerciale' => '',
                'Manager' => '',
                'Contact' => '',
                'Status' => '',
            ];
        }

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



      public function formatePhoneNumber($phoneNumber) {
        if (empty($phoneNumber)) {
            return '';
        }

        $formattedNumber = $phoneNumber;

        // Vérifier si le numéro commence par "225" et le formater en conséquence
        if (substr($phoneNumber, 0, 3) === "225") {
            $formattedNumber = substr($phoneNumber, 3); // Supprimer "225"
        }

        $groupes = str_split($formattedNumber, 2);
        // Joindre les groupes avec des espaces
        $formattedNumberFormate = implode(' ', $groupes);

        return $formattedNumberFormate;
    }


    public function query()
    {
        $user = User::find($this->userId);

        $query = AgribusinessSign::query()
            ->orderByDesc('created_at')
            ->whereNotIn('matricule', function ($query) {
                $query->select('reference')
                    ->from('agribusinesses');
            });

        return $query;
    }
}
