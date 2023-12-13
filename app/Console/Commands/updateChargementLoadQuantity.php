<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Chargement;

class updateChargementLoadQuantity extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:loadquantity';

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
        $chargement_id = 'd26eab56-070a-4692-993b-5f3014334cd3';
        $chargement = Chargement::find($chargement_id);
        $chargement_items = $chargement->chargementItems;
        $weight = 0;
        foreach($chargement_items as $item)
        {
            $weight = $weight + $item->weight;
        }
        $chargement->load_quantity = $weight;
        $chargement->save();

        return 0;
    }
}

