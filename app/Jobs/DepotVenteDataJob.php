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


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryDepotVente, $email, $filename)
    {
      $this->queryDepotVente = $queryDepotVente;
      $this->email = $email;
      $this->filename = $filename;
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

        $depotVenteIds =  collect($this->queryDepotVente)->pluck('id');
        $depotVente = DepotVente::whereIn('id', $depotVenteIds)->get();

        if($depotVente->count()>0)
        {

            foreach ($depotVente as $row) {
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
            }

        }else{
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
