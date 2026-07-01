<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Agribusiness;
use Illuminate\Bus\Queueable;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;

class ExportActiveAgribusinessDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryCooperative;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;
    public $userId;
    public $speculationId;

    public function __construct($queryCooperative, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryCooperative = $queryCooperative;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryCooperative['userId'] ?? null;
        $this->speculationId = $queryCooperative['speculation_id'] ?? null;
    }

    public function handle()
    {
        $user = User::find($this->userId);
        if (is_null($user)) {
            return;
        }

        $withDelegation = $user->isAdmin() || $user->isDeveloper();

        $data = [];

        Agribusiness::activeInCurrentCampaignsQuery($user, $this->speculationId, $this->startDate, $this->endDate)
            ->lazy(500)
            ->each(function ($row) use (&$data, $withDelegation) {
                $line = [
                    'Référence' => $row->reference,
                    'Sigle'     => $row->sigle,
                    'Nom'       => $row->name,
                ];

                if ($withDelegation) {
                    $line['Délégation régionale'] = $row->delegation_name;
                }

                $line['Réf. premier achat']  = $row->first_purchase_reference;
                $line['Date premier achat']  = !empty($row->first_purchase_date)
                    ? date('d-m-Y', strtotime($row->first_purchase_date))
                    : 'N/A';

                $data[] = $line;
            });

        // Ligne vide si aucun résultat (conserve les en-têtes dans le fichier).
        if (empty($data)) {
            $empty = [
                'Référence' => '',
                'Sigle'     => '',
                'Nom'       => '',
            ];
            if ($withDelegation) {
                $empty['Délégation régionale'] = '';
            }
            $empty['Réf. premier achat'] = '';
            $empty['Date premier achat'] = '';
            $data[] = $empty;
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SNT | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}
