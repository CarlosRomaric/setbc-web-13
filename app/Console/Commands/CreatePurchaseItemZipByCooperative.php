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
        $agribusiness = Agribusiness::where('reference', $this->option('coop'))->first();

        if (is_null($agribusiness)) {
            $this->error("Agribusiness is not found!");
            return 1;
        }

        $this->info("Processing purchases for: {$agribusiness->name}");

        // Use a single optimized query with joins instead of multiple queries
        // Note: Using ->get() because json_encode() in CreateZipFileFromQuery needs the full dataset
        $purchaseItemWeights = PurchaseItem::select('purchase_items.code', 'purchase_items.weight', 'purchase_items.purchase_id')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusiness->id)
            ->where('users.type', 'delegue')
            ->get();

        (new CreateZipFileFromQuery())->run($purchaseItemWeights, $agribusiness->reference, "zip-files/purchases");
        $this->info($agribusiness->name . " Purchases Zipped File was created Successfully");

        return 0;
    }
}
