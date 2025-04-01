<?php

namespace App\Console\Commands;

use App\Models\DepotVente;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class NotifyDepotVente extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dv:notify';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify admins with overdue depot vente purchases';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {

        $depotventes = DepotVente::where('due_date', '<', now())->where('status', 0)->get();
        $csvFilePath = storage_path('depotventes_non_regle_' . now()->format('Y-m-d') . '.csv');
        $file = fopen($csvFilePath, 'w');

        fputcsv($file, [
            "Nom du cooperative",
            "Matricule",
            "Contact Superviseur",
            "Contact Producteur",
            "Montant à régler",
            "Date initiale du DP",
            "Date limite de règlement"
        ]);


        $bar = $this->output->createProgressBar($depotventes->count());
        $bar->start();

        foreach ($depotventes as $dv) {
            $obj = [];
            $obj['Nom du cooperative'] = $dv->agribusiness->name;
            $obj['Matricule'] = $dv->agribusiness->reference;
            $obj['Contact Superviseur'] = $dv->agribusiness->phone;
            $obj['Contact Producteur'] = $dv->farmer->phone;
            $obj['Montant à régler'] = ($dv->purchase && $dv->purchase->purchaseItems) ? $dv->purchase->purchaseItems->sum('amount') : '-';
            $obj['Date initiale du DP'] = $dv->created_at;
            $obj['Date limite de règlement'] = $dv->due_date;

            fputcsv($file, $obj);
            $bar->advance();
        }


        fclose($file);
        $bar->finish();
        $this->info("\Late Depot ventes data has been exported to " . $csvFilePath);

        Mail::send([], [], function ($message) use ($csvFilePath) {
            $message->to([
                'i.fleifel@push-ci.com',
                'e.botcheme@push-ci.com',
                'agbozia@push-ci.com'
            ])->subject('SETBC | Rapport Depot Vente')
                ->attach($csvFilePath);
        });

        return 0;
    }
}