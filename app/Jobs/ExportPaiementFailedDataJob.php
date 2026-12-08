<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\PaiementFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ExportPaiementFailedDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryPaiementFailed;
    public $userId;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPaiementFailed, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPaiementFailed = $queryPaiementFailed;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryPaiementFailed['userId'] ?? null;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];

        $paiementFailedQuery = $this->query();

        // Filtre par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($this->startDate ?: null, $this->endDate ?: null)->appliquerA($paiementFailedQuery, 'created_at');

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $paiementFailedQuery->with(['user', 'farmer'])->lazy(500)->each(function ($row) use (&$data) {
            $numeroDelegue = $row->user ? $row->user->phone : '';
            $numeroFarmer =  $row->farmer ? $row->farmer->phone:'';

            $numeroDelegueFormate = $this->formatePhoneNumber($numeroDelegue);
            $numeroFarmerFormate = $this->formatePhoneNumber($numeroFarmer);

            if ($row->status == 'IMPAYE') {
                // Deux IMPAYE distincts dans l'export aussi : refuse (a relancer) ou en verification Push.
                $status = $row->isPendingVerification() ? 'EN VERIFICATION PUSH' : 'EN COURS';
            } else {
                $status = 'PAYE';
            }


            $data[] = [
                //'Date' => date_format_fr($row->created_at),
                'Date' => date('d-m-Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at)),
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type.' '.$status,
                'Numéro du délégué' => $numeroDelegueFormate,
                'Numéro du producteur'=>$numeroFarmerFormate,
                'Montant (XOF)'=>format_amount($row->amount),
                'Délégué'=>$row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        });

        Log::info('data count: ' . count($data));

        if (empty($data)) {
            $data[] = [
                'Date' => '',
                'Heure' => '',
                'Reference' => '',
                'Mode de paiement' => '',
                'Numéro du délegué' => '',
                'Numéro du producteur'=>'',
                'Montant (XOF)'=>'',
                'Délégué'=>'',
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

    public function query(): Builder
    {

        $user = User::where('id','=',$this->userId)->first();
        Log::info($user->type);

        if($user->type=="CONSEIL" || $user->type=="AUTRES")
        {
            $query = PaiementFailed::query()
                    ->where('status','IMPAYE')
                    ->orderByDesc('created_at')
                    ->with('user');
            return $query;
        }

        if($user->type=="DELEGATION")
        {
            Log::info($user->delegation->delegation_name);
            $query = PaiementFailed::query()
                    ->where('status','IMPAYE')
                    ->orderByDesc('created_at')
                    ->with('user')
                    ->whereHas('user', function($query) use ($user){
                        $query->where('departement','=', $user->delegation->delegation_name);
                    });
            return $query;
        }

        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG")
        {
            $query = PaiementFailed::query()
                    ->where('status','IMPAYE')
                    ->orderByDesc('created_at')
                    ->with('user')
                    ->whereHas('user', function($query) use ($user){
                        $query->where('agribusiness_id','=',$user->agribusiness_id);
                    });

            return $query;
        }



    }
}
