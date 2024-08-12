<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use Mail;

class ExportExcelTransactions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:transactions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Exports transactions to a CSV file with progress displayed.';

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
        $starting_date = "2023-06-01 00:00:00";
        $purchases = Purchase::with('farmer', 'purchaseItems', 'user', 'user.agribusiness')
            ->where('created_at', '>=', $starting_date)
            ->get();

        // Define the CSV file path
        $csvFilePath = storage_path('transactions.csv');

        // Open the file for writing
        $file = fopen($csvFilePath, 'w');

        // Write the header row
        fputcsv($file, [
            'Code Producteur',
            'Nom Producteur',
            'Date transaction',
            'Quantité vendue (Kg)',
            'Type d achat/statut',
            'Coût (FCFA)',
            'Montant réglé : carte (FCFA)',
            'Montant réglé : espèce (FCFA)',
            'Code délégué',
            'Délégué',
            'Code société coopérative',
            'Denomination',
            'Contact société coopérative'
        ]);

        // Start the progress bar
        $bar = $this->output->createProgressBar($purchases->count());
        $bar->start();

        // Process each purchase and write directly to the CSV file
        foreach ($purchases as $purchase) {
            $obj = [];
            $obj['code'] = $purchase->farmer->identifier;
            $obj['farmer'] = $purchase->farmer->firstname . ' ' . $purchase->farmer->lastname;
            $obj['created_at'] = $purchase->created_at;
            $obj['quantity'] = $purchase->purchaseItems->sum('weight');
            $obj['type'] = $purchase->type . ' / ' . $purchase->origin;
            $obj['total'] = $purchase->purchaseItems->sum('amount');
            $obj['push'] = $purchase->amount_push;
            $obj['cash'] = $obj['total'] - $obj['push'];
            $obj['code_delegue'] = $purchase->user->reference;
            $obj['delegue'] = $purchase->user->firstname . ' ' . $purchase->user->lastname;
            $obj['code_cooperative'] = $purchase->user->agribusiness->reference;
            $obj['name_cooperative'] = $purchase->user->agribusiness->name;
            $obj['contact_cooperative'] = $purchase->user->agribusiness->phone;

            // Write the data row to the CSV file
            fputcsv($file, $obj);

            // Advance the progress bar
            $bar->advance();
        }

        // Close the file
        fclose($file);

        // Finish the progress bar
        $bar->finish();

        $this->info("\nTransactions have been exported to " . $csvFilePath);

        Mail::send('emails.others.dailyReport', ['data' => []], function($message) use($csvFilePath) {
            $message->to([
                'i.fleifel@panelys.com',
                'e.botcheme@panelys.com'
                ])->subject('SETBC | Rapport Transactions');
            $message->attach($csvFilePath);
        });

        return 0;
    }
}