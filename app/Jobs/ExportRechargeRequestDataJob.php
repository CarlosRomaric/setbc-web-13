<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use Illuminate\Bus\Queueable;
use App\Models\RechargeRequest;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportRechargeRequestDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryRechargeRequest;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryRechargeRequest, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryRechargeRequest = $queryRechargeRequest;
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
        $query = RechargeRequest::query()
            ->where('status', '=', '0')
            ->orderByDesc('created_at');

        // Restriction par rôle utilisateur
        $userId = $this->queryRechargeRequest['userId'] ?? null;
        if ($userId) {
            $user = \App\Models\User::find($userId);
            if ($user && !$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent()) {
                $query->whereHas('user', function ($q) use ($user) {
                    $q->where(
                        !is_null($user->agribusiness_id) ? 'agribusiness_id' : 'buyer_id',
                        '=',
                        !is_null($user->agribusiness_id) ? $user->agribusiness_id : $user->buyer_id
                    );
                });
            }
        }

        // Filtre de recherche
        $search = $this->queryRechargeRequest['search'] ?? null;
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('amount', 'like', $search)
                  ->orWhere('created_at', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('firstname', 'like', '%' . $search . '%')
                         ->orWhere('lastname', 'like', '%' . $search . '%')
                         ->orWhere('phone', 'like', '%' . $search . '%')
                         ->orWhere('username', 'like', '%' . $search . '%');
                  });
            });
        }

        // Filtres de dates (priorité aux dates saisies dans le modal)
        $startDate = $this->startDate ?: ($this->queryRechargeRequest['start_date'] ?? null);
        $endDate   = $this->endDate   ?: ($this->queryRechargeRequest['end_date'] ?? null);

        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($startDate ?: null, $endDate ?: null)->appliquerA($query, 'created_at');

        $data = [];
        $hasData = false;

        $query->with('user')->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $date = date('d-m-Y', strtotime($row->created_at));
            $heure =  date('H:i:s', strtotime($row->created_at));

            $data[]=[
                'Delegue/Pisteur'=>$row->user->firstname.' '.$row->user->lastname,
                'montant'=> format_amount($row->amount).' FCFA',
                'Date de la demande'=> $date,
                'Heure de la demande'=> $heure,
            ];
        });

        if (!$hasData) {
            $data[]=[
                'Delegue/Pisteur'=>'',
                'montant'=>'',
                'Date de la demande'=>'',
                'Heure de la demande'=>'',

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
}
