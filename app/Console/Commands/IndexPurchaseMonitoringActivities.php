<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\MonitoringActivity;
use Illuminate\Support\Facades\Redis;

class IndexPurchaseMonitoringActivities extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'monitoring:index-purchases {--fresh : Clear existing index and rebuild from scratch}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Index purchase monitoring activities in Redis for fast lookup';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Starting to index purchase monitoring activities...');

        // Clear existing index if --fresh flag is provided
        if ($this->option('fresh')) {
            $this->info('Clearing existing index...');
            $this->clearIndex();
        }

        $query = MonitoringActivity::where('activity_type', 'GENERIC_API_REQUEST')
            ->where(function ($q) {
                $q->where('activity_input->path', 'like', '%api/v1/purchase/sms/store%')
                  ->orWhere('activity_input->path', 'like', '%api/v1/purchase/store%');
            });

        $total = $query->count();
        $this->info("Found {$total} purchase monitoring activities to index");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $indexed = 0;
        $skipped = 0;

        // Process in chunks to avoid memory issues
        $query->chunk(1000, function ($activities) use ($bar, &$indexed, &$skipped) {
            foreach ($activities as $activity) {
                $referenceSynchro = $activity->activity_input['parameters']['id'] ?? null;

                if ($referenceSynchro) {
                    // Store in Redis: activity_purchase:{reference_synchro} => monitoring_activity_id
                    Redis::set("activity_purchase:{$referenceSynchro}", $activity->id);
                    $indexed++;
                } else {
                    $skipped++;
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        $this->info("✓ Indexing complete!");
        $this->info("  - Indexed: {$indexed}");
        $this->info("  - Skipped (no reference): {$skipped}");

        return 0;
    }

    /**
     * Clear all existing purchase activity index entries in Redis
     */
    private function clearIndex()
    {
        $keys = Redis::keys('activity_purchase:*');

        if (count($keys) > 0) {
            $deleted = Redis::del(...$keys);
            $this->info("Deleted {$deleted} existing index entries");
        } else {
            $this->info("No existing index entries found");
        }
    }
}
