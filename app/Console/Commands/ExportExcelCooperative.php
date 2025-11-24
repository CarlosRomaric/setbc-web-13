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
use Illuminate\Support\Facades\Redis;
use Setbc\CooperativeGroup\Services\CooperativeGroupService;

class ExportExcelCooperative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:cooperative {--start= : Starting date (YYYY-MM-DD)} {--end= : Ending date (YYYY-MM-DD)} {--email= : Email address to send the report}';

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
        $startDate = $this->option('start');
        $endDate = $this->option('end');
        $email = $this->option('email');
        
        // Use provided dates or default values
        $starting_date = $startDate ? $startDate . " 00:00:00" : "2024-10-01 00:00:00";
        $ending_date = $endDate ? $endDate . " 23:59:59" : "2026-09-30 23:59:59";

        // Get cooperatives to exclude from "Cooperative Test de Panelys" group
        $cooperativesToExclude = $this->getTestCooperativesToExclude();
        
        // Get all agribusinesses excluding the test cooperatives
        $agribusinesses = Agribusiness::whereNotIn('id', $cooperativesToExclude)->get();

        // Define the CSV file path with date range
        $startFormatted = date('Y-m-d', strtotime($starting_date));
        $endFormatted = date('Y-m-d', strtotime($ending_date));
        $csvFilePath = storage_path("cooperatives_{$startFormatted}_to_{$endFormatted}.csv");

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

            // Process delegue users in chunks of 2000 to avoid SQL Server parameter limit (2100)
            foreach ($delegueUsers->chunk(2000) as $userBatch) {
                $weight = PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                    ->where('purchases.created_at', '>=', $starting_date)
                    ->where('purchases.created_at', '<=', $ending_date)
                    ->whereIn('purchases.user_id', $userBatch)
                    ->sum('purchase_items.weight');

                $totalPurchaseItemsWeight += $weight;
            }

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

            // Get unique farmers count - process in chunks to avoid SQL Server parameter limit
            $uniqueFarmerIds = collect();

            foreach ($delegueUsers->chunk(2000) as $userBatch) {
                $farmerIds = Purchase::where('created_at', '>=', $starting_date)
                    ->where('created_at', '<=', $ending_date)
                    ->whereIn('user_id', $userBatch)
                    ->distinct()
                    ->pluck('farmer_id');

                $uniqueFarmerIds = $uniqueFarmerIds->merge($farmerIds);
            }

            $obj['producteurs_unique'] = $uniqueFarmerIds->unique()->count();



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

        // Determine email recipients
        $recipients = $email ? [$email] : [
            'i.fleifel@panelys.com',
            'e.botcheme@panelys.com'
        ];

        Mail::send([], [], function ($message) use ($csvFilePath, $recipients, $starting_date, $ending_date) {
            $message->to($recipients)
                ->subject('SETBC | Rapport Cooperative (' . date('d/m/Y', strtotime($starting_date)) . ' - ' . date('d/m/Y', strtotime($ending_date)) . ')')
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