<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Purchase;
use App\Models\Year;
use App\Models\Speculation;
use Illuminate\Support\Facades\DB;

class LinkPurchasesToSpeculations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchases:link-to-speculations 
                            {--cacao : Link all purchases to cacao speculation}
                            {--cafe : Link all purchases to cafe speculation}
                            {--by-date : Attempt to link purchases based on date ranges of active years}
                            {--dry-run : Show what would be updated without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Link existing purchases to speculations (cacao or cafe)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting the process to link purchases to speculations...');
        
        // Récupérer les IDs des spéculation cacao et café
        $cacaoSpeculationId = '003d4339-ef3d-42e3-987c-d3f17ef557ba';
        $cafeSpeculationId = '003d4339-ef3d-42e3-987c-d3f17ef557bd';
        
        // Vérifier que les spéculation existent
        $cacaoSpeculation = Speculation::find($cacaoSpeculationId);
        $cafeSpeculation = Speculation::find($cafeSpeculationId);
        
        if (!$cacaoSpeculation) {
            $this->error("Cacao speculation with ID {$cacaoSpeculationId} not found!");
            return 1;
        }
        
        if (!$cafeSpeculation) {
            $this->error("Cafe speculation with ID {$cafeSpeculationId} not found!");
            return 1;
        }
        
        $dryRun = $this->option('dry-run');
        
        if ($dryRun) {
            $this->info('Running in DRY RUN mode - no changes will be made');
        }
        
        // Récupérer toutes les années actives pour les deux spéculation
        $cacaoYears = Year::where('speculation_id', $cacaoSpeculationId)
                         ->where('state', 1)
                         ->get();
        
        $cafeYears = Year::where('speculation_id', $cafeSpeculationId)
                        ->where('state', 1)
                        ->get();
        
        if ($cacaoYears->isEmpty()) {
            $this->error("No active years found for cacao speculation!");
            return 1;
        }
        
        if ($cafeYears->isEmpty()) {
            $this->error("No active years found for cafe speculation!");
            return 1;
        }
        
        $this->info("Found {$cacaoYears->count()} active cacao years and {$cafeYears->count()} active cafe years");
        
        // Récupérer les achats sans année définie ou avec une année problématique
        $purchases = Purchase::where(function($query) {
                    $query->whereNull('year_id')
                          ->orWhere('year_id', '');
                })
                ->orWhereDoesntHave('year') // Achats dont l'année n'existe plus
                ->get();
        
        $totalPurchases = $purchases->count();
        
        if ($totalPurchases === 0) {
            $this->info('No purchases to update!');
            return 0;
        }
        
        $this->info("Found {$totalPurchases} purchases without proper year association...");
        
        // Déterminer la stratégie de liaison
        if ($this->option('by-date')) {
            $this->info('Using date-based linking strategy...');
            $result = $this->linkByDate($purchases, $cacaoYears, $cafeYears, $dryRun);
        } elseif ($this->option('cacao') || !$this->option('cafe')) {
            // Par défaut, ou avec --cacao : associer à cacao
            $this->info('Linking all purchases to cacao...');
            $year = $cacaoYears->first(); // Utiliser la première année active de cacao
            $result = $this->linkToSpecificYear($purchases, $year->id, 'cacao', $dryRun);
        } else {
            // Avec --cafe : associer à café
            $this->info('Linking all purchases to cafe...');
            $year = $cafeYears->first(); // Utiliser la première année active de café
            $result = $this->linkToSpecificYear($purchases, $year->id, 'cafe', $dryRun);
        }
        
        $this->info("Process completed: {$result['updated']} purchases updated, {$result['errors']} errors");
        
        return $result['errors'] > 0 ? 1 : 0;
    }
    
    private function linkByDate($purchases, $cacaoYears, $cafeYears, $dryRun)
    {
        $updated = 0;
        $errors = 0;
        $skipped = 0;
        
        $bar = $this->output->createProgressBar($purchases->count());
        $bar->start();
        
        foreach ($purchases as $purchase) {
            $yearToUse = null;
            
            // Tenter de trouver une année correspondant à la date de l'achat
            $purchaseDate = $purchase->created_at;
            
            // Recherche dans les années de cacao
            foreach ($cacaoYears as $year) {
                // On va essayer de déterminer l'année basée sur le champ 'year' de la table years
                if (strpos($purchaseDate->format('Y'), $year->year) !== false || 
                    $purchaseDate->format('Y') == $year->year) {
                    $yearToUse = $year;
                    $specName = 'cacao';
                    break;
                }
            }
            
            // Si aucune année de cacao ne correspond, essayer les années de café
            if (!$yearToUse) {
                foreach ($cafeYears as $year) {
                    if (strpos($purchaseDate->format('Y'), $year->year) !== false || 
                        $purchaseDate->format('Y') == $year->year) {
                        $yearToUse = $year;
                        $specName = 'cafe';
                        break;
                    }
                }
            }
            
            // En dernier recours, essayer de déterminer selon la période de l'année
            if (!$yearToUse) {
                // Typiquement, cacao est récolté en octobre-avril, café en avril-septembre
                // Mais sans information précise, on assigne à cacao par défaut
                $yearToUse = $cacaoYears->first();
                $specName = 'cacao';
            }
            
            if ($yearToUse) {
                if (!$dryRun) {
                    try {
                        $purchase->update(['year_id' => $yearToUse->id]);
                        $updated++;
                    } catch (\Exception $e) {
                        $this->error("Error updating purchase {$purchase->id}: " . $e->getMessage());
                        $errors++;
                    }
                } else {
                    $updated++;
                    $this->line("Would update purchase {$purchase->id} to {$specName} year {$yearToUse->name}");
                }
            } else {
                $skipped++;
            }
            
            $bar->advance();
        }
        
        $bar->finish();
        $this->newLine();
        
        return [
            'updated' => $updated,
            'errors' => $errors,
            'skipped' => $skipped
        ];
    }
    
    private function linkToSpecificYear($purchases, $yearId, $specName, $dryRun)
    {
        $updated = 0;
        $errors = 0;
        
        $bar = $this->output->createProgressBar($purchases->count());
        $bar->start();
        
        foreach ($purchases as $purchase) {
            if (!$dryRun) {
                try {
                    $purchase->update(['year_id' => $yearId]);
                    $updated++;
                } catch (\Exception $e) {
                    $this->error("Error updating purchase {$purchase->id}: " . $e->getMessage());
                    $errors++;
                }
            } else {
                $updated++;
                $this->line("Would update purchase {$purchase->id} to {$specName}");
            }
            
            $bar->advance();
        }
        
        $bar->finish();
        $this->newLine();
        
        return [
            'updated' => $updated,
            'errors' => $errors,
            'skipped' => 0
        ];
    }
}