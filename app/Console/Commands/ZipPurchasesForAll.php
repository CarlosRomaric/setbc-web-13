<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use App\Models\Agribusiness;

class ZipPurchasesForAll extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:purchasesAll';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'zip purchase items of all cooperatives';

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
        // Get all agribusinesses
        $agribusinesses = Agribusiness::all();
        
            try {
                foreach ($agribusinesses as $agribusiness) {

                    $this->info("Cooperative: ".$agribusiness->name .":");
    
                        Artisan::call('zip:items', [
                            '--coop' => $agribusiness->reference
                        ]);
                    
                    $this->info("Purchase Items of Cooperative ".$agribusiness->name ." has been zipped successfully.");
        
                }
    
                $this->info("The zip files for all cooperatives were created successfully.");
    
            } catch (\Exception $e) {
                $this->error("Error: {$e->getMessage()}");
            }
        return 0;
    }
}
