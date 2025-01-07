<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Reclamation;
use Mail;

class SendDailyReportReclamation extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'report:reclamation';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send daily report of reclamation to the admin';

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
        //send report j-1
        $reclamations = Reclamation::whereDate('created_at', now()->subDay())->get();
        $result = [];
        foreach ($reclamations as $reclamation) {
            $result[] = [
                'id' => $reclamation->id,
                'reference' => $reclamation->reference,
                'transaction_date' => $reclamation->transaction_date,
                'delegue' => $reclamation->purchase->delegue->first_name . ' ' . $reclamation->purchase->delegue->last_name,
                'producteur' => $reclamation->producteur,
                'montant' => $reclamation->montant,
                'poids' => $reclamation->poids,
                'purchase_id' => $reclamation->purchase->reference,
                'user_id' => $reclamation->user->first_name . ' ' . $reclamation->user->last_name,
                'year_id' => $reclamation->year->speculation->name,
            ];
        }

        //create a csv file and send it to the admin by email
        $filename = 'reclamation_report_' . now()->subDay()->format('Y-m-d') . '.csv';
        $file = fopen(storage_path($filename), 'w');
        fputcsv($file, ['ID', 'Reference', 'Transaction Date', 'Delegue', 'Producteur', 'Montant', 'Poids', 'Purchase ID', 'User ID', 'Year ID']);
        foreach ($result as $row) {
            fputcsv($file, $row);
        }
        fclose($file);

        //send email
        $to_email = [
            'i.fleifel@push-ci.com',
            'e.botcheme@push-ci.com',
            'a.nadou@push-ci.com',
            'agbozia@push-ci.com',
        ];
        $data = [];
        $data['title'] = 'Rapport Quotidien de Réclamation';
        $data['body'] = 'Please find attached the daily report of reclamation';
        $data['filename'] = $filename;

        Mail::send([], $data, function ($message) use ($to_email, $data) {
            $message->to($to_email)
                ->subject('Daily Report of Reclamation')
                ->attach(storage_path($data['filename']));
        });

        return 0;
    }
}
