<?php

namespace App\Jobs;

use App\Models\DepotVente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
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
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        $statusPaiement ='';

        // Récupérer les paramètres de la requête
        $depotVenteIds = $this->queryDepotVente['ids'] ?? [];
        $search = $this->queryDepotVente['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryDepotVente['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryDepotVente['end_date'] ?? null;

        // Construire la requête
        $query = DepotVente::query()
            ->with('farmer', 'purchase')
            ->orderByDesc('created_at');

        if (!empty($depotVenteIds)) {
            $query->whereIn('id', $depotVenteIds);
        }

        if ($search) {
            $query->whereHas('farmer', function ($query) use ($search) {
                $query->where('lastname', 'like', '%' . $search . '%');
                $query->orWhere('firstname', 'like', '%' . $search . '%');
                $query->orWhere('phone', 'like', '%' . $search . '%');
                $query->orWhere('civility', 'like', '%' . $search . '%');
            });
            $query->orWhereHas('purchase', function ($query) use ($search) {
                $query->where('reference', 'like', '%' . $search . '%');
            });
        }

        // Filtrer par date si les dates sont spécifiées
        if ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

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
            ])->subject('SETBC | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }
}
