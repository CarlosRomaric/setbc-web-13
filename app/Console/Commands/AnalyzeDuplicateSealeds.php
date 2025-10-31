<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Sealed;
use Illuminate\Support\Facades\DB;

class AnalyzeDuplicateSealeds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed:analyze-duplicates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Analyze duplicate sealed codes and their status distribution';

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
        $this->info('Starting duplicate sealed analysis...');
        $this->newLine();

        // Get all duplicate codes
        $duplicateCodes = DB::table('sealeds')
            ->select('code', DB::raw('COUNT(*) as count'))
            ->whereNotNull('code')
            ->groupBy('code')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $totalDuplicateCodes = $duplicateCodes->count();
        $totalDuplicateSealeds = $duplicateCodes->sum('count');

        $this->info("📊 DUPLICATE SEALED ANALYSIS");
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->info("Total unique duplicate codes: {$totalDuplicateCodes}");
        $this->info("Total duplicate sealed records: {$totalDuplicateSealeds}");
        $this->newLine();

        // Analyze each duplicate code
        $mixedStatusCount = 0;
        $sameStatusCount = 0;
        $usedCount = 0;
        $noUsedCount = 0;

        $this->info("📋 DETAILED ANALYSIS BY STATUS:");
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");

        foreach ($duplicateCodes as $duplicate) {
            $sealeds = Sealed::where('code', $duplicate->code)->get();

            $statuses = $sealeds->pluck('statut')->unique()->filter()->values();

            if ($statuses->count() > 1) {
                $mixedStatusCount++;
                $this->warn("⚠️  Code: {$duplicate->code} - Mixed Status ({$duplicate->count} records)");
                foreach ($sealeds as $sealed) {
                    $this->line("   - ID: {$sealed->id}, Status: " . ($sealed->statut ?? 'NULL'));
                }
            } else {
                $sameStatusCount++;
                $status = $statuses->first() ?? 'NULL';

                if ($status === 'USED') {
                    $usedCount += $duplicate->count;
                } elseif ($status === 'NO USED') {
                    $noUsedCount += $duplicate->count;
                }
            }
        }

        $this->newLine();
        $this->info("📈 STATUS DISTRIBUTION:");
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->info("Duplicate codes with MIXED status (USED & NO USED): {$mixedStatusCount}");
        $this->info("Duplicate codes with SAME status: {$sameStatusCount}");
        $this->newLine();
        $this->info("Total duplicate sealeds with status 'USED': {$usedCount}");
        $this->info("Total duplicate sealeds with status 'NO USED': {$noUsedCount}");

        $this->newLine();
        $this->info('✅ Analysis completed!');

        return 0;
    }
}
