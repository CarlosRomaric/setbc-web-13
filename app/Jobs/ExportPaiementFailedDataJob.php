<?php

namespace App\Jobs;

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
        if ($this->startDate) {
            $paiementFailedQuery->where('created_at', '>=', $this->startDate . ' 00:00:00');
        }

        if ($this->endDate) {
            $paiementFailedQuery->where('created_at', '<=', $this->endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $paiementFailedQuery->with(['user'])->lazy(500)->each(function ($row) use (&$data) {
            if (isset($row->sender)) {
                $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage

                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);

                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);

                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
            } else {
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
            }

            if(isset($row->farmer->phone)){
                $numeroTelephoneFarmer =  $row->farmer->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupesFarmer = str_split($numeroTelephoneFarmer, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormateFarmer = implode(' ', $groupesFarmer);
            }

            if($row->status == 'IMPAYE'){
                $status = 'EN COURS';
            }else{
                $status = 'PAYE';
            }


            $data[] = [
                //'Date' => date_format_fr($row->created_at),
                'Date' => date('d-m-Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at)),
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type.' '.$status,
                'Numéro du délégué' => $numeroTelephoneFormate,
                'Numéro du producteur'=>$numeroTelephoneFormateFarmer,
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
            ])->subject('SETBC | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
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
