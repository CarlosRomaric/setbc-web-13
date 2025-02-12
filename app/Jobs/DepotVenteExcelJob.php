<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class DepotVenteExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $data;
    public $fileName;
    public $email;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($data, $email, $fileName)
    {
        $this->data = $data;
        $this->fileName = $fileName;
        $this->email = $email;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        
        $csvFilePath = storage_path($this->fileName.'.csv');

        $file = fopen($csvFilePath, 'w');
        fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF)); // Ajouter BOM pour UTF-8

        fputcsv($file, [
            'Réference',
            'Producteur', 
            'Numéro de téléphone', 
            'Montant',
            'Statut de paiement',
            'Quantité achetée (Kg)',
            'Date d\'échéance',
        ]);

        foreach ($this->data as $row) {

            if($row->status =="1"){
                $statusPaiement = "Paiement effectué";
            }else{
                $statusPaiement = "Paiement non effectué";
            }

            $obj = [];
            $obj['reference'] = $row->purchase->reference;
            $obj['producteur'] = $row->farmer->civility." ".$row->farmer->lastname." ".$row->farmer->firstname;
            $obj['numero_telephone'] = $row->farmer->phone;
            $obj['montant'] = format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->amount;
            }, 0)).'  FCFA';
            $obj['status_paiement'] = $statusPaiement;
            $obj['qte_achete'] =  $row->purchase->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->weight;
            }, 0);
            $obj['date_echeance'] = date("d-m-Y", strtotime($row->due_date));

            fputcsv($file, $obj);

        }

         // Close the file
         fclose($file); 

         Mail::send([], [], function ($message) use ($csvFilePath) {
            $message->to([
                $this->email,
            ])->subject('liste des dépots ventes')
              ->attach($csvFilePath);
        });

        return 0;
    }
}
