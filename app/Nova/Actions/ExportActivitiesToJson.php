<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\MonitoringActivity;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Fields\Select;

class ExportActivitiesToJson extends Action
{
    use Queueable;

    /**
     * The displayable name of the action.
     *
     * @var string
     */
    public $name = 'Export to JSON';

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $includeRelations = $fields->get('include_relations', 'basic');

        $exportData = $models->map(function ($activity) use ($includeRelations) {
            $data = [
                'id' => $activity->id,
                'activity_type' => $activity->activity_type,
                'status' => $activity->status,
                'activity_input' => $activity->activity_input,
                'activity_output' => $activity->activity_output,
                'departement' => $activity->departement,
                'ip_address' => $activity->ip_address,
                'user_agent' => $activity->user_agent,
                'created_at' => $activity->created_at?->toISOString(),
                'updated_at' => $activity->updated_at?->toISOString(),
            ];

            // Add related data based on selection
            if ($includeRelations !== 'basic') {
                if ($activity->user) {
                    $data['user'] = [
                        'id' => $activity->user->id,
                        'name' => $activity->user->name,
                        'email' => $activity->user->email,
                    ];
                }

                if ($activity->agribusiness) {
                    $data['agribusiness'] = [
                        'id' => $activity->agribusiness->id,
                        'name' => $activity->agribusiness->name,
                        'code' => $activity->agribusiness->code ?? null,
                    ];
                }

                if ($includeRelations === 'full') {
                    // Include related purchase if available
                    $purchase = $activity->findPurchase();
                    if ($purchase) {
                        $data['related_purchase'] = [
                            'id' => $purchase->id,
                            'reference' => $purchase->reference,
                            'reference_synchro' => $purchase->reference_synchro,
                            'amount' => $purchase->amount,
                            'status' => $purchase->status ?? null,
                        ];
                    }
                }
            }

            return $data;
        })->toArray();

        // Generate filename with timestamp
        $timestamp = now()->format('Y-m-d_His');
        $filename = "monitoring_activities_export_{$timestamp}.json";

        // Prepare JSON content
        $jsonData = [
            'exported_at' => now()->toISOString(),
            'total_records' => count($exportData),
            'export_type' => $includeRelations,
            'activities' => $exportData,
        ];

        $jsonContent = json_encode($jsonData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        // Save to storage (backup)
        $path = "exports/{$filename}";
        Storage::put($path, $jsonContent);

        // Save to public directory for download
        $publicPath = public_path("exports/{$filename}");
        file_put_contents($publicPath, $jsonContent);

        // Return download response
        return Action::download(
            url("exports/{$filename}"),
            $filename
        );
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Select::make('Include Relations', 'include_relations')
                ->options([
                    'basic' => 'Basic (Activity data only)',
                    'with_relations' => 'With Relations (User & Agribusiness)',
                    'full' => 'Full (All related data including Purchases)',
                ])
                ->default('basic')
                ->help('Choose how much related data to include in the export')
                ->rules('required'),
        ];
    }
}
