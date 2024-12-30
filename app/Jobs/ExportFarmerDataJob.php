<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Farmer;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;

class ExportFarmerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $userId;
    public $email;
    public $batchSize; // Taille des lots (1000 ou 2000)
    public $filenamePrefix; // Préfixe du nom de fichier

    public function __construct($userId, $email, $filenamePrefix = 'export_farmer', $batchSize = 1000)
    {
        $this->userId = $userId;
        $this->email = $email;
        $this->batchSize = $batchSize;
        $this->filenamePrefix = $filenamePrefix;
    }

    public function handle()
    {
        // Récupérer l'utilisateur
        $user = User::findOrFail($this->userId);

        // Construire la requête de base
        $query = $this->buildQuery($user);

        // Découper la requête en lots
        $query->chunk($this->batchSize, function ($farmers, $batchNumber) {
            // Préparer les données pour le fichier Excel
            $data = $this->prepareData($farmers);

            // Générer le fichier Excel pour ce lot
            $filename = "{$this->filenamePrefix}_batch_{$batchNumber}.xlsx";
            $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

            // Envoyer l'email pour ce fichier
            $this->sendEmail($filePath, $filename);
        });
    }

    private function buildQuery(User $user)
    {
        if ($user->type === "DELEGATION") {
            return Farmer::query()
                ->with('purchases')
                ->whereHas('purchases.user.agribusiness', function ($query) use ($user) {
                    $query->where('delegation_id', '=', $user->delegation_id);
                });
        }

        if ($user->isAdmin() || $user->isDeveloper()) {
            return Farmer::query();
        }

        $agribusinessId = $user->agribusiness->id;

        return Farmer::whereHas('purchases.user', function ($query) use ($agribusinessId) {
            $query->where('agribusiness_id', $agribusinessId);
        });
    }

    private function prepareData($farmers)
    {
        $data = [];

        foreach ($farmers as $farmer) {
            $year = app(\App\Actions\GetSelectedYear::class)->run();

            $weight = $farmer->purchases()
                ->where('year_id', $year->id)
                ->get()
                ->reduce(function ($total, $purchase) {
                    return $total + $purchase->purchaseItems->sum('weight');
                }, 0);

                $agribusiness = $farmer->agribusiness;
                $delegationName = $agribusiness && $agribusiness->delegation ? $agribusiness->delegation->delegation_name : 'N/A';

            $data[] = [
                'Matricule' => $farmer->identifier,
                'Nom et prénoms' => $farmer->civility . ' ' . $farmer->lastname . ' ' . $farmer->firstname . ' ' . $farmer->phone,
                'Département ' => optional($farmer->agribusiness)->departement,
                'Délégation'=>$delegationName,
                'Qte vendue /Quota' => $weight . ' / ' . $farmer->getQuotaFarmers(),
                'Montant réglé (FCFA)' => format_amount($farmer->totalAmountQuery($farmer->id)),
                'Montant réglé en PUSH / ' => format_amount($farmer->totalPushAmountQuery($farmer->id)),
                'Montant réglé en CASH (FCFA)' => format_amount($farmer->totalAmountQuery($farmer->id) - $farmer->totalPushAmountQuery($farmer->id))
            ];
        }

        return $data;
    }

    private function sendEmail($filePath, $filename)
    {
        Mail::send([], [], function ($message) use ($filePath, $filename) {
            $message->to($this->email)
                ->subject('SETBC | Exportation en Excel')
                ->attachData($filePath, $filename, [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}
