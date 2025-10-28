<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;
use Setbc\CooperativeGroup\Services\CooperativeGroupService;

class ExportExcelTransactions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:transactions {--start= : Starting date (YYYY-MM-DD)} {--end= : Ending date (YYYY-MM-DD)}';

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
        $startDate = $this->option('start');
        $endDate = $this->option('end');
        
        // Use provided dates or default values
        $starting_date = $startDate ? $startDate . " 00:00:00" : "2024-10-01 00:00:00";
        $ending_date = $endDate ? $endDate . " 23:59:59" : "2026-09-30 23:59:59";

        // Get cooperatives to exclude from "Cooperative Test de Panelys" group
        $cooperativesToExclude = $this->getTestCooperativesToExclude();

        // Define the CSV file path with date range
        $startFormatted = date('Y-m-d', strtotime($starting_date));
        $endFormatted = date('Y-m-d', strtotime($ending_date));
        $csvFilePath = storage_path("transactions_{$startFormatted}_to_{$endFormatted}.csv");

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

        // Build the base query excluding test cooperatives
        $purchaseQuery = Purchase::with('farmer', 'purchaseItems', 'user', 'user.agribusiness')
            ->where('created_at', '>=', $starting_date)
            ->where('created_at', '<', $ending_date);
        
        // Exclude purchases from test cooperatives
        if (!empty($cooperativesToExclude)) {
            $purchaseQuery->whereHas('user', function ($query) use ($cooperativesToExclude) {
                $query->whereNotIn('agribusiness_id', $cooperativesToExclude);
            });
        }

        // Count total purchases for the progress bar
        $totalPurchases = $purchaseQuery->count();
        $bar = $this->output->createProgressBar($totalPurchases);
        $bar->start();

        // Process purchases in chunks
        $purchaseQuery->chunk(1000, function ($purchases) use ($file, $bar) {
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
                    $obj['code_delegue'] = $purchase->user?->reference ?? '';
                    $obj['delegue'] = $purchase->user ? ($purchase->user->firstname . ' ' . $purchase->user->lastname) : '';
                    $obj['code_cooperative'] = $purchase->user?->agribusiness?->reference ?? '';
                    $obj['name_cooperative'] = $purchase->user?->agribusiness?->name ?? '';
                    $obj['contact_cooperative'] = $purchase->user?->agribusiness?->phone ?? '';
                    $obj['dr'] = $purchase->user?->agribusiness?->delegation?->delegation_name ?? '';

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
        Mail::send([], [], function ($message) use ($csvFilePath, $starting_date, $ending_date) {
            $message->to([
                'i.fleifel@panelys.com',
                'e.botcheme@panelys.com'
            ])->subject('SETBC | Rapport Transactions (' . date('d/m/Y', strtotime($starting_date)) . ' - ' . date('d/m/Y', strtotime($ending_date)) . ')')
                ->attach($csvFilePath);
        });

        return 0;
    }

    /**
     * Get cooperatives that belong to "Cooperative Test de Panelys" group
     */
    private function getTestCooperativesToExclude()
    {
        try {
            $cooperativeGroupService = new CooperativeGroupService();
            
            // Get all groups
            $groups = $cooperativeGroupService->getAllGroups();
            
            // Find the "Cooperative Test de Panelys" group
            $testGroup = null;
            foreach ($groups as $group) {
                if ($group['name'] === 'Cooperative Test de Panelys') {
                    $testGroup = $group;
                    break;
                }
            }
            
            // Return the cooperative IDs if the group exists, otherwise empty array
            if ($testGroup && isset($testGroup['cooperatives'])) {
                $this->info('Excluding ' . count($testGroup['cooperatives']) . ' test cooperatives from export.');
                return $testGroup['cooperatives'];
            }
            
            return [];
        } catch (\Exception $e) {
            $this->warn('Could not retrieve test cooperatives group: ' . $e->getMessage());
            return [];
        }
    }
}