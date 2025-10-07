<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Purchase;
use App\Models\Farmer;

class QueryData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'query:data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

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
    $purchases = Purchase::whereBetween('created_at', ['2025-07-01 00:00:00', '2025-07-10 00:00:00'])
        ->distinct()
        ->pluck('farmer_id');

    $farmers = Farmer::whereIn('id', $purchases)
        ->select('phone', 'firstname', 'lastname', 'departement')
        ->get()
        ->toArray();

    $filename = storage_path('app/farmers.csv');
    $file = fopen($filename, 'w');

    // Write the header
    fputcsv($file, ['phone', 'firstname', 'lastname', 'departement']);

    // Write the data rows
    foreach ($farmers as $farmer) {
        fputcsv($file, [
            $farmer['phone'],
            $farmer['firstname'],
            $farmer['lastname'],
            $farmer['departement'],
        ]);
    }

    fclose($file);

    $this->info("CSV file created: " . $filename);

    return 0;
}


}
