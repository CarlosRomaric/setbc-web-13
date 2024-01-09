<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Actions\CreateZipFileFromQuery;
use Carbon\Carbon;

class CreatePurchaseItemZipByCooperative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:items {--coop= : Specify the reference.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Zip the purchase items of the cooperative in order to synchronize them';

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
        $purchase_items = [];
        $agribusiness = Agribusiness::where('reference',$this->option('coop'))->get()->first();
        if(!is_null($agribusiness))
        {
            $agribusiness_id = $agribusiness->id;
            $users = User::where('agribusiness_id',$agribusiness_id)->where('type','delegue')->get()->pluck('id');
            $purchases = Purchase::whereIn('user_id',$users)->get()->pluck('id');
            $purchaseItemWeights = PurchaseItem::
            whereIn('purchase_id', $purchases)
            ->get(['code','weight','purchase_id']);

            
            (new CreateZipFileFromQuery())->run($purchaseItemWeights, $agribusiness->reference, "zip-files/purchases");
            $this->info($agribusiness->name . " Purchases Zipped File was created Successfully");
        }else{
            $this->error("Agribusiness is not found!");
        }








        return 0;
    }
}
