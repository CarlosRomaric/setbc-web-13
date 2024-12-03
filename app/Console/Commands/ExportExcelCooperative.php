<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Chargement;
use App\Models\Rechargement;

use App\Models\User;
use Illuminate\Support\Facades\Mail;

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
        $starting_date = "2024-10-01 00:00:00";
        $ending_date = "2026-9-30 23:59:59";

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
            'Volume chargements constitués (Kg)',
            'DR',
            'Producteurs unique',
            'Bank',
            'POS'
        ]);

        // Start the progress bar
        $bar = $this->output->createProgressBar($agribusinesses->count());
        $bar->start();

        foreach ($agribusinesses as $agribusiness) {
            $obj = [];
            $obj['code'] = $agribusiness->reference;
            $obj['denomination'] = $agribusiness->name;

            // Calculate quantity of purchases
            $delegueUsers = User::where('agribusiness_id', $agribusiness->id)
                ->where('type', 'delegue')
                ->pluck('id');

            $totalPurchaseItemsWeight = 0;

            Purchase::where('created_at', '>=', $starting_date)
                ->where('created_at', '<=', $ending_date)
                ->whereIn('user_id', $delegueUsers)
                ->chunk(1000, function ($purchases) use (&$totalPurchaseItemsWeight) {
                    $purchaseIds = $purchases->pluck('id');

                    PurchaseItem::whereIn('purchase_id', $purchaseIds)
                        ->chunk(1000, function ($purchaseItems) use (&$totalPurchaseItemsWeight) {
                            $totalPurchaseItemsWeight += $purchaseItems->sum('weight');
                        });
                });

            $obj['quantity'] = $totalPurchaseItemsWeight;

            // Calculate number and volume of chargements
            $adgUsers = User::where('agribusiness_id', $agribusiness->id)
                ->where('type', 'ADG')
                ->pluck('id');

            $chargementCount = 0;
            $chargementVolume = 0;

            Chargement::where('created_at', '>=', $starting_date)
                ->where('created_at', '<=', $ending_date)
                ->whereIn('user_id', $adgUsers)
                ->where('status', 'Terminé')
                ->chunk(1000, function ($chargements) use (&$chargementCount, &$chargementVolume) {
                    $chargementCount += $chargements->count();
                    $chargementVolume += $chargements->sum('load_quantity');
                });

            $obj['chargements'] = $chargementCount;
            $obj['volume_chargements'] = $chargementVolume;
            $obj['dr'] = $agribusiness->delegation->delegation_name;

            $totalUniqueFarmers = 0;

            Purchase::where('created_at', '>=', $starting_date)
                ->where('created_at', '<=', $ending_date)
                ->whereIn('user_id', $delegueUsers)
                ->chunk(1000, function ($purchases) use (&$totalUniqueFarmers) {
                    $uniqueFarmers = $purchases->pluck('farmer_id')->unique();
                    $totalUniqueFarmers += $uniqueFarmers->count();
                });

            $obj['producteurs_unique'] = $totalUniqueFarmers;



            $coopUsers = User::where('agribusiness_id', $agribusiness->id)
                ->whereIn('type', ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR'])
                ->pluck('id');

            $obj['bank'] = 0;
            $obj['pos'] = 0;

            // Retrieve the data for both 'BANQUE' and 'POS' types in a single query
            $rechargements = Rechargement::where('created_at', '>=', $starting_date)
                ->where('created_at', '<=', $ending_date)
                ->whereIn('user_id', $coopUsers)
                ->where('status', 'TOP UP DONE')
                ->whereIn('type', ['BANQUE', 'POS']) // Filter by both 'BANQUE' and 'POS' types
                ->get();

            // Iterate through the retrieved data and sum based on the type
            foreach ($rechargements as $rechargement) {
                if ($rechargement->type == 'BANQUE') {
                    $obj['bank'] += $rechargement->amount;
                } elseif ($rechargement->type == 'POS') {
                    $obj['pos'] += $rechargement->amount;
                }
            }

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

        Mail::send([], [], function ($message) use ($csvFilePath) {
            $message->to([
                'i.fleifel@panelys.com',
                'e.botcheme@panelys.com'
            ])->subject('SETBC | Rapport Cooperative')
                ->attach($csvFilePath);
        });

        return 0;
    }
}