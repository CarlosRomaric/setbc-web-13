<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PurchaseItem;

class GetSealedFromChargementLogs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:sealeds';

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
        $sealeds = json_decode(file_get_contents(storage_path('sealedsChargement.json')));


        $chargement_id = "9dcb039e-bcb5-46c6-b699-354661955698";
        $storage_id = "bf0fc3ba-fc9a-4155-ad88-f4cf1068246c";

        $items =[];

        foreach($sealeds as $sealed)
        {
          $weight = $this->getWeight($sealed->code);

          $obj = [
            'weight'=>$weight,
            'code'=>$sealed->code,
            'chargement_id'=>$chargement_id,
            'storage_id'=>$storage_id
          ];

          array_push($items,$obj);
        }

        $dto = [
          'items'=>$items,
          'status'=>'En pause'
        ];

        file_put_contents(storage_path('verified_purchase_chargement.json'),json_encode($dto));

        return 0;
    }

    public function getWeight($code)
    {
      $pruchaseItem = PurchaseItem::where('code',$code)->get()->first();
      return $pruchaseItem->weight;
    }
}
