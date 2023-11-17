<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PurchaseItem;

class FixChargement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:fix';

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
        $verified_puchases = file_get_contents(storage_path('chargement.json'));
        $verified_puchases = json_decode($verified_puchases);
        $verified_puchases = $verified_puchases->items;
        $output = [];
        $chargement_id = 'f5da6032-2688-4e71-b4bc-8353211245ef';
        foreach($verified_puchases as $item)
        {
            $obj = [
                "weight"=>$this->getWeight($item->code),
                "code"=> $item->code,
                "status"=> "CORRECT",
                "purchase_id"=> $item->purchase_id,
                "chargement_id"=> $chargement_id,
                "storage_id"=> $item->storage_id
            ];
            
            array_push($output,$obj);
        }
        file_put_contents(storage_path('output.json'),json_encode($output));
        return 0;
    }

    public function getWeight($code)
    {
        $item = PurchaseItem::whereCode($code)->get()->first();
        return $item->weight;
    }
}
