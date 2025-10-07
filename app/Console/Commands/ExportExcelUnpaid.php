<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;

use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class ExportExcelUnPaid extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:tr:unpaid';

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
        $starting_date = "2020-01-01 00:00:00";
        $ending_date = "2025-07-31 23:59:59";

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
            'Contact société coopérative',
            'DR'
        ]);



        // Count total purchases for the progress bar
	$totalPurchases = Purchase::where('created_at', '>=', $starting_date)->where('created_at', '<', $ending_date)
	->whereHas('paiementFaileds',function($q){$q->where('status','IMPAYE');})
	->count();
        $bar = $this->output->createProgressBar($totalPurchases);
        $bar->start();

        // Process purchases in chunks
        Purchase::with('farmer', 'purchaseItems', 'user', 'user.agribusiness')
	    ->whereHas('paiementFaileds',function($q){$q->where('status','IMPAYE');})
            ->where('created_at', '>=', $starting_date)
            ->where('created_at', '<', $ending_date)
            ->chunk(1000, function ($purchases) use ($file, $bar) {
                foreach ($purchases as $purchase) {
                    $obj = [];
                    $obj['code'] = (!is_null($purchase->farmer->matricule_fixed) && strpos($purchase->farmer->matricule, '15') === 0) ? $purchase->farmer->matricule_fixed : $purchase->farmer->identifier;
                    $obj['farmer'] = $purchase->farmer->firstname . ' ' . $purchase->farmer->lastname;
                    $obj['created_at'] = Carbon::parse($purchase->created_at)->format('d/m/Y H:i:s');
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
                    $obj['dr'] = $purchase->user->agribusiness->delegation->delegation_name;

                    // Write the data row to the CSV file
                    fputcsv($file, $obj);

                    // Advance the progress bar
                    $bar->advance();
                }
            });

        // Close the file
        fclose($file);

        // Finish the progress bar
        $bar->finish();

        $this->info("\nTransactions have been exported to " . $csvFilePath);

        // Send the email with the CSV file attached
        Mail::send([], [], function ($message) use ($csvFilePath) {
            $message->to([
                'i.fleifel@panelys.com',
                'e.botcheme@panelys.com'
            ])->subject('SETBC | Rapport Paiement en attentes > 2020')
                ->attach($csvFilePath);
        });

        return 0;
    }
}
