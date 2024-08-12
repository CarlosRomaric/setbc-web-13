<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Chargement;
use App\Models\User;
use Mail;
class ExportExcelCooperative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:cooperative';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Export cooperative data to a CSV file.';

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

        $agribusinesses = Agribusiness::all();

        // Define the CSV file path
        $csvFilePath = storage_path('cooperatives.csv');

        // Open the file for writing
        $file = fopen($csvFilePath, 'w');

        // Write the header row
        fputcsv($file, [
            'Code Cooperative',
            'Denomination',
            'Qté achetée (Kg)',
            'Nombre de chargements constitués',
            'Volume chargements constitués (Kg)'
        ]);

        // Start the progress bar
        $bar = $this->output->createProgressBar($agribusinesses->count());
        $bar->start();

        foreach($agribusinesses as $agribusiness) {
            $obj = [];
            $obj['code'] = $agribusiness->reference;
            $obj['denomination'] = $agribusiness->name;

            // Calculate quantity of purchases
            $users = User::where('agribusiness_id', $agribusiness->id)
                ->where('type', 'delegue')
                ->pluck('id')
                ->toArray();
            $purchases = Purchase::where('created_at','>=',$starting_date)->whereIn('user_id', $users)
                ->pluck('id')
                ->toArray();
            $purchaseItems = PurchaseItem::whereIn('purchase_id', $purchases)
                ->sum('weight');
            $obj['quantity'] = $purchaseItems;

            // Calculate number and volume of chargements
            $users = User::where('agribusiness_id', $agribusiness->id)
                ->where('type', 'ADG')
                ->pluck('id')
                ->toArray();
            $chargements = Chargement::whereIn('user_id', $users)
                ->where('status', 'Terminé');
            $obj['chargements'] = $chargements->count();
            $obj['volume_chargements'] = $chargements->sum('load_quantity');

            // Write the data row to the CSV file
            fputcsv($file, $obj);

            // Advance the progress bar
            $bar->advance();
        }

        // Close the file
        fclose($file);

        // Finish the progress bar
        $bar->finish();

        $this->info("\nCooperative data has been exported to " . $csvFilePath);

        Mail::send('emails.others.dailyReport', ['data' => []], function($message) use($csvFilePath) {
            $message->to([
                'i.fleifel@panelys.com',
                'e.botcheme@panelys.com'
                ])->subject('SETBC | Rapport Cooperative');
            $message->attach($csvFilePath);
        });

        return 0;
    }
}