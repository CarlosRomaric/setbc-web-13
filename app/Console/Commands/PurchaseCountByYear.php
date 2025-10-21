<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use App\Models\Year;
use App\Models\Speculation;
use Illuminate\Support\Facades\DB;

class PurchaseCountByYear extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:count-by-year {--speculation= : Filter by speculation name (cafe, cacao, etc.)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Count purchases by year for active campaigns';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $speculationFilter = $this->option('speculation');

        $query = DB::table('purchases')
            ->select(
                'years.name as year_name',
                'years.year as year_value', 
                'speculations.speculation_name',
                DB::raw('COUNT(purchases.id) as purchase_count')
            )
            ->join('years', 'purchases.year_id', '=', 'years.id')
            ->join('speculations', 'years.speculation_id', '=', 'speculations.id')
            ->where('years.state', 1); // Only active campaigns

        if ($speculationFilter) {
            $query->where('speculations.speculation_name', 'LIKE', '%' . $speculationFilter . '%');
        }

        $query->groupBy('years.id', 'speculations.id')
            ->orderBy('years.year', 'desc');

        $results = $query->get();

        if ($results->isEmpty()) {
            $this->info('Aucune donnée trouvée pour les critères sélectionnés.');
            return 0;
        }

        $this->info("Résultats: Nombre d'achats par année pour les campagnes actives");
        $this->table(
            ['Année', 'Valeur', 'Spéculation', 'Nombre d\'achats'],
            $results->map(function ($item) {
                return [
                    $item->year_name,
                    $item->year_value,
                    $item->speculation_name,
                    $item->purchase_count
                ];
            })
        );

        // Additional breakdown by speculation type
        $this->info("\nRépartition par type de spéculation:");
        
        $bySpeculation = $results->groupBy('speculation_name')
            ->map(function($items) {
                return $items->sum('purchase_count');
            });

        foreach ($bySpeculation as $speculation => $count) {
            $this->info("- {$speculation}: {$count} achats");
        }

        return 0;
    }
}