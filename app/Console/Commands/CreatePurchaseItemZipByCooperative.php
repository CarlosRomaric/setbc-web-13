<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Actions\CreateZipFileFromQuery;
use App\Actions\CreateIncrementalZipFileFromQuery;
use Carbon\Carbon;

class CreatePurchaseItemZipByCooperative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:items
                            {--coop= : Specify the reference.}
                            {--since= : Only include items created since this datetime}
                            {--incremental : Use incremental mode (append to existing file)}';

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

        $since = $this->option('since');
        $incremental = $this->option('incremental');

        $this->info("Processing purchases for: {$agribusiness->name}");

        // Build query
        $query = PurchaseItem::select(
                'purchase_items.code',
                'purchase_items.weight',
                'purchase_items.purchase_id',
                'purchases.year_id',
                'years.name as year_name',
                'speculations.speculation_name',
                \Illuminate\Support\Facades\DB::raw('CASE WHEN chargement_items.id IS NOT NULL THEN "chargé" ELSE "non chargé" END as chargement_status')
            )
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->leftJoin('years', 'purchases.year_id', '=', 'years.id')
            ->leftJoin('speculations', 'years.speculation_id', '=', 'speculations.id')
            ->leftJoin('sealeds', 'sealeds.code', '=', 'purchase_items.code')
            ->leftJoin('chargement_items', 'chargement_items.sealed_id', '=', 'sealeds.id')
            ->where('users.agribusiness_id', $agribusiness->id)
            ->where('users.type', 'delegue');

        // Add time filter if specified
        if ($since) {
            $query->where('purchase_items.created_at', '>=', $since);
            $this->info("Filtering items created since: {$since}");
        }

        $purchaseItemWeights = $query->get();

        if ($purchaseItemWeights->isEmpty()) {
            $this->warn("No purchase items found for {$agribusiness->name}");
            return 0;
        }

        // Use incremental or full mode
        if ($incremental) {
            $stats = (new CreateIncrementalZipFileFromQuery())->run(
                $purchaseItemWeights,
                $agribusiness->reference,
                "zip-files/purchases",
                true // Enable deduplication
            );

            $this->info($agribusiness->name . " Purchases - Incremental Update:");
            $this->info("  - Added: {$stats['added']} new items");
            $this->info("  - Skipped: {$stats['skipped']} duplicates");
            $this->info("  - Total items in file: {$stats['total_items']}");
        } else {
            (new CreateZipFileFromQuery())->run($purchaseItemWeights, $agribusiness->reference, "zip-files/purchases");
            $this->info($agribusiness->name . " Purchases Zipped File was created Successfully (Full rewrite: {$purchaseItemWeights->count()} items)");
        }

        return 0;
    }
}
