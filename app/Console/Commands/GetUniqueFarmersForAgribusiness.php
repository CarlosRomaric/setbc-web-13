<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Farmer;
use Carbon\Carbon;

class GetUniqueFarmersForAgribusiness extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'agribusiness:unique-farmers 
                            {reference : The agribusiness reference}
                            {--start= : Start date (Y-m-d format)}
                            {--end= : End date (Y-m-d format)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Get the count of unique farmers who made purchases through an agribusiness during a specific period';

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
        $reference = $this->argument('reference');
        $startDate = $this->option('start') ? Carbon::parse($this->option('start'))->startOfDay() : null;
        $endDate = $this->option('end') ? Carbon::parse($this->option('end'))->endOfDay() : null;

        // Find the agribusiness by reference
        $agribusiness = Agribusiness::where('reference', $reference)->first();

        if (!$agribusiness) {
            $this->error("Agribusiness with reference '{$reference}' not found.");
            return 1;
        }

        $this->info("Agribusiness: {$agribusiness->name} (Reference: {$agribusiness->reference})");

        // Build the query to get unique farmers through purchases
        $query = Purchase::query()
            ->select('farmer_id')
            ->distinct()
            ->whereHas('user', function ($q) use ($agribusiness) {
                $q->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
            });

        // Apply date filters if provided
        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
            $this->info("Start date: {$startDate->format('Y-m-d')}");
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
            $this->info("End date: {$endDate->format('Y-m-d')}");
        }

        // Get the count of unique farmers
        $uniqueFarmersCount = $query->count();

        $this->line('');
        $this->info("═══════════════════════════════════════════════════");
        $this->info("Total unique farmers: {$uniqueFarmersCount}");
        $this->info("═══════════════════════════════════════════════════");

        // Show additional statistics
        if ($this->confirm('Do you want to see additional statistics?', true)) {
            $this->showAdditionalStats($agribusiness, $startDate, $endDate);
        }

        // Show farmer list if requested
        if ($uniqueFarmersCount > 0 && $uniqueFarmersCount <= 100) {
            if ($this->confirm('Do you want to see the list of farmers? (Limited to 100)', false)) {
                $this->showFarmersList($agribusiness, $startDate, $endDate);
            }
        }

        return 0;
    }

    /**
     * Show additional statistics for the agribusiness
     */
    private function showAdditionalStats($agribusiness, $startDate, $endDate)
    {
        $this->line('');
        $this->info('Additional Statistics:');
        $this->info('─────────────────────────────────────────────────');

        // Total purchases count
        $purchasesQuery = Purchase::query()
            ->whereHas('user', function ($q) use ($agribusiness) {
                $q->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
            });

        if ($startDate) {
            $purchasesQuery->where('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $purchasesQuery->where('created_at', '<=', $endDate);
        }

        $totalPurchases = $purchasesQuery->count();
        $this->info("Total purchases: {$totalPurchases}");

        // Total amount
        $totalAmount = $purchasesQuery->sum('amount_push');
        $this->info("Total amount: " . number_format($totalAmount, 0, ',', ' ') . " XOF");

        // Active delegates count
        $activeDelegatesCount = $agribusiness->users()
            ->where('type', 'DELEGUE')
            ->where('status', 1)
            ->count();
        $this->info("Active delegates: {$activeDelegatesCount}");

        // Average purchases per farmer
        $uniqueFarmersCount = $purchasesQuery->distinct('farmer_id')->count('farmer_id');
        if ($totalPurchases > 0 && $uniqueFarmersCount > 0) {
            $avgPurchasesPerFarmer = round($totalPurchases / $uniqueFarmersCount, 2);
            $this->info("Average purchases per farmer: {$avgPurchasesPerFarmer}");
        }
    }

    /**
     * Show list of farmers who made purchases
     */
    private function showFarmersList($agribusiness, $startDate, $endDate)
    {
        $this->line('');
        $this->info('Farmers List:');
        $this->info('─────────────────────────────────────────────────');

        $farmersQuery = Farmer::query()
            ->select('farmers.*')
            ->join('purchases', 'farmers.id', '=', 'purchases.farmer_id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusiness->id)
            ->where('users.type', 'DELEGUE')
            ->distinct();

        if ($startDate) {
            $farmersQuery->where('purchases.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $farmersQuery->where('purchases.created_at', '<=', $endDate);
        }

        $farmers = $farmersQuery->limit(100)->get();

        $headers = ['#', 'Identifier', 'Name', 'Phone', 'Purchases'];
        $rows = [];

        foreach ($farmers as $index => $farmer) {
            $purchaseCount = Purchase::where('farmer_id', $farmer->id)
                ->whereHas('user', function ($q) use ($agribusiness) {
                    $q->where('agribusiness_id', $agribusiness->id)
                      ->where('type', 'DELEGUE');
                })
                ->when($startDate, function ($q) use ($startDate) {
                    $q->where('created_at', '>=', $startDate);
                })
                ->when($endDate, function ($q) use ($endDate) {
                    $q->where('created_at', '<=', $endDate);
                })
                ->count();

            $rows[] = [
                $index + 1,
                $farmer->identifier ?? 'N/A',
                trim(($farmer->firstname ?? '') . ' ' . ($farmer->lastname ?? '')),
                $farmer->phone ?? 'N/A',
                $purchaseCount
            ];
        }

        $this->table($headers, $rows);
    }
}
