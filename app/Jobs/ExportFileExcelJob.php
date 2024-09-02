<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use App\Mail\ExcelExportMail;

class ExportFileExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

  
    public $data;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($data, $email, $filename)
    {
     
       $this->data = $data;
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
         // Générer le contenu CSV en mémoire
        $csvContent = $this->generateCsvContent();

        // Envoyer le fichier CSV par email en pièce jointe
        Mail::to($this->email)->send(new ExcelExportMail($csvContent, $this->filename));
        
    }

    protected function generateCsvContent()
    {
        $csv = fopen('php://temp', 'r+');

        // Ajouter les en-têtes (assumez que les clés des données sont les en-têtes)
        fputcsv($csv, array_keys($this->data[0]));

        // Ajouter les données
        foreach ($this->data as $row) {
            fputcsv($csv, $row);
        }

        rewind($csv);
        $csvContent = stream_get_contents($csv);
        fclose($csv);

        return $csvContent;
    }
}
