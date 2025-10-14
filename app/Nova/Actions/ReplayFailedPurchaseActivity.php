<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Textarea;
use App\Models\MonitoringActivity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;

class ReplayFailedPurchaseActivity extends Action
{
    use InteractsWithQueue, Queueable;

    /**
     * The displayable name of the action.
     *
     * @var string
     */
    public $name = 'Replay Failed Purchase';

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $activityIds = $models->pluck('id')->toArray();
        $totalCount = count($activityIds);

        if ($totalCount === 0) {
            return Action::danger('No activities selected for replay.');
        }

        // Validate all activities are failed
        $invalidActivities = $models->filter(function ($activity) {
            return $activity->status !== 'failed';
        });

        if ($invalidActivities->count() > 0) {
            return Action::danger('Only failed activities can be replayed. Please select only failed activities.');
        }

        // For replay, we pass the current user as the "replayed_by" user
        // The command will extract the original user_id from the activity input
        Log::info("Nova action - Calling replay command", [
            'total_activities' => $totalCount,
            'activity_ids' => $activityIds,
            'replayed_by' => auth()->user()->id ?? 'unknown',
            'notes' => $fields->get('notes'),
        ]);

        // Call the Artisan command to handle the replay
        // Note: We don't pass user_id here - the command will extract it from activity input
        try {
            $exitCode = Artisan::call('purchases:replay-failed', [
                'activity_ids' => $activityIds,
                '--notes' => $fields->get('notes'),
                '--replayed_by' => auth()->user()->id ?? null,
            ]);

            $output = Artisan::output();

            Log::info("Nova action - Command completed", [
                'exit_code' => $exitCode,
                'output' => $output,
            ]);

            // Parse output to extract success/failure counts
            $successCount = 0;
            $failCount = 0;

            if (preg_match('/Successful:\s*(\d+)/', $output, $matches)) {
                $successCount = (int)$matches[1];
            }

            if (preg_match('/Failed:\s*(\d+)/', $output, $matches)) {
                $failCount = (int)$matches[1];
            }

            // Return appropriate message based on results
            if ($exitCode === 0 && $successCount > 0 && $failCount === 0) {
                return Action::message("✓ Successfully replayed {$successCount} of {$totalCount} activity(ies)!");
            } elseif ($successCount > 0 && $failCount > 0) {
                return Action::danger("Partially completed: {$successCount} succeeded, {$failCount} failed out of {$totalCount}. Check logs for details.");
            } elseif ($failCount > 0) {
                return Action::danger("All {$totalCount} replays failed. Check logs for error details.");
            } else {
                return Action::message("Replay completed for {$totalCount} activity(ies). Check logs for results.");
            }

        } catch (\Exception $e) {
            Log::error("Nova action - Command failed", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Action::danger("Failed to execute replay command: " . $e->getMessage());
        }
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Textarea::make('Notes', 'notes')
                ->help('Optional notes about why this activity is being replayed')
                ->nullable()
                ->rows(3)
        ];
    }
}
