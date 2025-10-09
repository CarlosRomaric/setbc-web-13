<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Sealed;
use App\Models\SealedBadge;
use App\Models\Lot;
use App\Models\Departement;
use Carbon\Carbon;

class GenerateSealeds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealeds:generate
                            {prefix : Prefix for the sealed codes (e.g., 08232400)}
                            {from : Starting number (e.g., 1)}
                            {to : Ending number (e.g., 1000)}
                            {--department= : Department code (optional)}
                            {--lot-type=BARCODE : Type of lot (default: BARCODE)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate sealed codes in a range with a specific prefix';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $prefix = $this->argument('prefix');
        $from = (int) $this->argument('from');
        $to = (int) $this->argument('to');
        $departmentCode = $this->option('department');
        $lotType = $this->option('lot-type');

        // Validation
        if ($from > $to) {
            $this->error('Starting number must be less than or equal to ending number');
            return 1;
        }

        $total = $to - $from + 1;

        // Confirm before proceeding
        $this->info("About to generate {$total} sealed codes:");
        $this->info("  Prefix: {$prefix}");
        $this->info("  Range: {$from} to {$to}");
        $this->info("  Example: {$prefix}" . str_pad($from, 6, "0", STR_PAD_LEFT));

        if (!$this->confirm('Do you want to proceed?')) {
            $this->info('Aborted');
            return 0;
        }

        // Create Lot
        $lot = $this->createLot($departmentCode, $lotType);
        $this->info("Created lot #: {$lot->num} (Type: {$lot->type})");

        // Get all existing codes in this range to check for duplicates (MUCH faster than individual queries)
        $this->info("Checking for existing sealeds...");
        $existingCodes = Sealed::whereBetween('code', [
            $prefix . str_pad($from, 6, "0", STR_PAD_LEFT),
            $prefix . str_pad($to, 6, "0", STR_PAD_LEFT)
        ])->pluck('code')->toArray();

        $existingCodesSet = array_flip($existingCodes); // Convert to hash map for O(1) lookup
        $this->info("Found " . count($existingCodes) . " existing sealeds");

        // Progress bar
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $sealedBadgeId = null;
        $created = 0;
        $skipped = 0;
        $batch = [];
        $batchSize = 1000; // Insert 1000 at a time

        $now = Carbon::now();

        for ($i = $from; $i <= $to; $i++) {
            // Create a new sealed badge every 101 codes or at the start
            if ($i % 101 == 0 || $i == $from) {
                // Flush current batch before creating new badge
                if (!empty($batch)) {
                    Sealed::insert($batch);
                    $created += count($batch);
                    $batch = [];
                }

                $sealedBadge = SealedBadge::create([
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $sealedBadgeId = $sealedBadge->id;
            }

            // Generate code with 6-digit padding
            $paddedNumber = str_pad($i, 6, "0", STR_PAD_LEFT);
            $code = $prefix . $paddedNumber;

            // Check if sealed already exists (O(1) lookup in hash map)
            if (isset($existingCodesSet[$code])) {
                $skipped++;
                $bar->advance();
                continue;
            }

            // Add to batch
            $batch[] = [
                'id' => \Illuminate\Support\Str::uuid(),
                'code' => $code,
                'sealed_badge_id' => $sealedBadgeId,
                'statut' => 'NO USED',
                'lot_id' => $lot->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Insert batch when it reaches batch size
            if (count($batch) >= $batchSize) {
                Sealed::insert($batch);
                $created += count($batch);
                $batch = [];
            }

            $bar->advance();
        }

        // Insert remaining batch
        if (!empty($batch)) {
            Sealed::insert($batch);
            $created += count($batch);
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("✓ Generation complete!");
        $this->info("  - Created: {$created}");
        $this->info("  - Skipped (already exist): {$skipped}");
        $this->info("  - Total: {$total}");
        $this->info("  - Lot #: {$lot->num}");

        return 0;
    }

    /**
     * Create a lot for the sealeds
     */
    private function createLot($departmentCode, $lotType)
    {
        $currentYear = date('y');
        $currentMonth = date('m');

        // If department code provided, use it, otherwise use default
        if ($departmentCode) {
            $department = Departement::where('code_ccc', $departmentCode)->first();
            if ($department) {
                $deptCode = sprintf('%02d', $department->code_ccc);
            } else {
                $deptCode = sprintf('%02d', $departmentCode);
            }
        } else {
            $deptCode = '00';
        }

        $lotNumber = Lot::count() + 1;

        // Create lot with incremental number
        // Note: 'num' field stores the incremental number, not the full formatted string
        return Lot::create([
            'num' => $lotNumber,
            'number' => $lotNumber,
            'type' => $lotType,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }
}
