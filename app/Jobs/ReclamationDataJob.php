<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Reclamation;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ReclamationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $userId;
    public $user;
    public $queryReclamation;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryReclamation, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryReclamation = $queryReclamation;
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
        $userId = $this->queryReclamation['userId'];
        $user = User::find($userId);

        $query = Reclamation::with('agribusiness.delegation');

        if($user->type =="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG")
        {
            $query = $query->where('agribusiness_id', '=', $user->agribusiness_id);
        }

        // Appliquer les filtres de date si présents
        $startDate = $this->startDate;
        $endDate = $this->endDate;

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->where('created_at', '>=', $startDate);
        } elseif ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        $isAdmin = in_array($user->type, ['ADMINISTRATEUR', 'AUTRES']);

        $data = [];
        $hasData = false;

        $query->lazy()->each(function ($row) use (&$data, &$hasData, $isAdmin) {
            $hasData = true;

            $item = [
                'Reference'            => $row->reference,
                'Date' => date('d-m-Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at)),
                'Délégation régionale' => optional(optional($row->agribusiness)->delegation)->delegation_name ?? 'N/A',
                'Matricule de la coopérative' => optional($row->agribusiness)->reference ?? 'N/A',
                'Coopérative'          => optional($row->agribusiness)->name ?? 'N/A',
                'Canal'                => $row->canal,
                'initiateur'           => $row->initiator,
                'Numéro de téléphone'  => $row->phone,
                'Email'                => $row->email,
                'Motif'                => $row->motif,
                'Type de réclamation'  => $row->reclamation_type,
                'Description'          => $row->description,
                'Statut'               => $row->statut,
            ];

            if ($isAdmin) {
                $item['Matricule de la coopérative'] = optional($row->agribusiness)->reference ?? 'N/A';
                $item['Sigle']                       = optional($row->agribusiness)->sigle ?? 'N/A';
            }

            $data[] = $item;
        });

        if (!$hasData) {
            $empty = [
                'Reference'                   => '',
                'Date'                        => '',
                'Heure'                       => '',
                'Délégation régionale'        => '',
                'Matricule de la coopérative' => '',
                'Coopérative'                 => '',
                'Canal'                       => '',
                'initiateur'                  => '',
                'Numéro de téléphone'         => '',
                'Email'                       => '',
                'Motif'                       => '',
                'Type de réclamation'         => '',
                'Description'                 => '',
                'Statut'                      => '',
            ];

            if ($isAdmin) {
                $empty['Sigle'] = '';
            }

            $data[] = $empty;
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


    public function query($queryReclamation)
    {
        $userId = $queryReclamation['userId'];
        $user = User::find($userId);

        $query = Reclamation::with('agribusiness');

        if($user->type =="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG")
        {
            $query = $query->where('agribusiness_id', '=', $user->agribusiness_id);
        }

        // Appliquer les filtres de date si présents
        $startDate = $this->startDate;
        $endDate = $this->endDate;

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->where('created_at', '>=', $startDate);
        } elseif ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        return $query;
    }
}
