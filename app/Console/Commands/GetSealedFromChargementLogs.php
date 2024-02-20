<?php

namespace App\Console\Commands;
use Exception\Exception;
use Illuminate\Console\Command;
use App\Models\PurchaseItem;

class GetSealedFromChargementLogs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:sealeds {--chargement_id= : Chargement ID} {--storage_id= : The storage ID}';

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
        $sealeds = json_decode(file_get_contents(storage_path('store_verified_body.json')));

        $chargement_id = $this->option('chargement_id');
        $storage_id = $this->option('storage_id');
        $items =[];
        foreach($sealeds as $sealed)
        {
          $weight = $this->getWeight($sealed->code);
          if(!is_null($weight))
          {
              $obj = [
                'weight'=>$weight,
                'code'=>$sealed->code,
                'chargement_id'=>$chargement_id,
                'storage_id'=>$storage_id
              ];
    
              array_push($items,$obj);
          }

        }

        $dto = [
          'items'=>$items,
          'status'=>'En pause'
        ];

        file_put_contents(storage_path('chargement_body.json'),json_encode($dto));

        return 0;
    }

    public function getWeight($code)
    {
	      $purchaseItem = PurchaseItem::where('code',$code)->get()->first();
		if(!is_null($purchaseItem))
		{
			return $purchaseItem->weight;
		}else{
			var_dump("issue with code ".$code); 
			return null;
		}
 	}
}