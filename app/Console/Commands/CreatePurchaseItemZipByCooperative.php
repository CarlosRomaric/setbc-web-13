<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Agribusiness;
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
        $query = DB::table('purchase_items')
            ->select(
                'purchase_items.code',
                'purchase_items.weight',
                'pw.total_weight',
                'purchase_items.purchase_id',
                'purchases.year_id',
                'purchases.type',
                'years.name as year_name',
                'speculations.speculation_name',
                DB::raw("CASE WHEN ci.id IS NOT NULL THEN N'chargé' ELSE N'non chargé' END AS chargement_status")
            )
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->leftJoin('years', 'purchases.year_id', '=', 'years.id')
            ->leftJoin('speculations', 'years.speculation_id', '=', 'speculations.id')
            ->leftJoin('sealeds as s_charge', 's_charge.code', '=', 'purchase_items.code')
            ->leftJoin('chargement_items as ci', 'ci.sealed_id', '=', 's_charge.id')
            ->leftJoin(DB::raw('(SELECT code, SUM(weight) as total_weight FROM purchase_items GROUP BY code) as pw'), 'pw.code', '=', 'purchase_items.code')
            ->where('users.agribusiness_id', $agribusiness->id)
            ->where('users.type', 'delegue');

        // Add time filter if specified
        if ($since) {
            $query->where('purchase_items.created_at', '>=', $since);
            $this->info("Filtering items created since: {$since}");
        }

        $itemCount = (clone $query)->count();

        if ($itemCount === 0) {
            $this->warn("No purchase items found for {$agribusiness->name}");
            return 0;
        }

        $purchaseItemWeights = $query->cursor();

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
            $this->info($agribusiness->name . " Purchases Zipped File was created Successfully (Full rewrite: {$itemCount} items)");
        }

        return 0;
    }
}
