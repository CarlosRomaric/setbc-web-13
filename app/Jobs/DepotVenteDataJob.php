<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\Depotvente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;


class DepotVenteDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDepotVente;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryDepotVente, $email, $filename, $startDate = null, $endDate = null)
    {
      $this->queryDepotVente = $queryDepotVente;
      $this->email = $email;
      $this->filename = $filename;
      $this->startDate = $startDate;
      $this->endDate = $endDate;
    }

    /**
     * Build the query for DepotVente data
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function query()
    {
        $user  = User::find($this->queryDepotVente['userId']);
        return Depotvente::query()
            ->with('farmer', 'purchase')
            ->where('agribusiness_id', $user->agribusiness_id)
            ->orderByDesc('created_at');
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        $statusPaiement ='';

        // Récupérer les paramètres de la requête

        $startDate = $this->startDate ?? $this->queryDepotVente['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryDepotVente['end_date'] ?? null;

        // Construire la requête en appelant la méthode query()
        $query = $this->query();

        // Filtrer par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($startDate ?: null, $endDate ?: null)->appliquerA($query, 'created_at');

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data, &$statusPaiement) {
            if($row->status =="1"){
                $statusPaiement = "Paiement effectué";
            }else{
                $statusPaiement = "Paiement non effectué";
            }

            $data[] = [
                'Réference'=>$row->purchase->reference,
                'producteur' => $row->farmer->civility." ".$row->farmer->lastname." ".$row->farmer->firstname,  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Numéro de téléphone' => $row->farmer->phone,
                'Montant' => format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)).'  FCFA',
                'Statut de paiement'=>$statusPaiement,
                'Quantité achetée (Kg)' => $row->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Date d\'échéance' => date("d-m-Y", strtotime($row->due_date)),
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Réference'=>'',
                'producteur' => '',
                'Numéro de téléphone' => '',
                'Montant' => '',
                'Statut de paiement'=>'',
                'Quantité achetée (Kg)' => '',
                'Date d\'échéance' => '',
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
