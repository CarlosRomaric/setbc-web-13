<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Http\Requests\NovaRequest;

class ExportFarmersToCsv extends Action
{
    use Queueable;

    /**
     * The displayable name of the action.
     *
     * @var string
     */
    public $name = 'Export to CSV';

    /**
     * Disable automatic transactions for SQL Server compatibility
     *
     * @var bool
     */
    public $withoutActionEvents = true;

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        // Get the agribusiness ID from the request
        $request = request();
        $viaResourceId = $request->input('viaResourceId');

        if (empty($viaResourceId)) {
            return Action::danger('Could not determine the cooperative.');
        }

        // Get the agribusiness name for the filename
        $agribusiness = \App\Models\Agribusiness::find($viaResourceId);
        $agribusinessName = $agribusiness ? preg_replace('/[^A-Za-z0-9_-]/', '_', $agribusiness->name) : 'unknown';

        // Generate filename with timestamp
        $timestamp = now()->format('Y-m-d_His');
        $filename = "farmers_{$agribusinessName}_{$timestamp}.csv";

        // Ensure exports directory exists
        $exportDir = public_path('exports');
        if (!file_exists($exportDir)) {
            mkdir($exportDir, 0755, true);
        }

        $filePath = $exportDir . '/' . $filename;

        try {
            // Query farmers with purchase statistics
            $farmers = DB::table('purchases')
                ->select(
                    'farmers.id',
                    'farmers.identifier',
                    'farmers.firstname',
                    'farmers.lastname',
                    'farmers.phone',
                    'farmers.cni',
                    DB::raw('COUNT(DISTINCT purchases.id) as purchase_count'),
                    DB::raw('SUM(purchases.amount_push) as total_amount'),
                    DB::raw('MIN(purchases.created_at) as first_purchase_date'),
                    DB::raw('MAX(purchases.created_at) as last_purchase_date')
                )
                ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $viaResourceId)
                ->where('users.type', 'DELEGUE')
                ->groupBy('farmers.id', 'farmers.identifier', 'farmers.firstname', 'farmers.lastname', 'farmers.phone', 'farmers.cni')
                ->orderBy('farmers.lastname')
                ->orderBy('farmers.firstname')
                ->get();

            // Open file for writing
            $file = fopen($filePath, 'w');

            // Add UTF-8 BOM for Excel compatibility
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Write header row
            fputcsv($file, [
                'Identifiant',
                'Nom',
                'Prénom',
                'Téléphone',
                'CNI',
                'Nombre d\'achats',
                'Montant total (XOF)',
                'Premier achat',
                'Dernier achat'
            ], ';');

            // Write data rows
            foreach ($farmers as $farmer) {
                fputcsv($file, [
                    $farmer->identifier,
                    $farmer->lastname,
                    $farmer->firstname,
                    $farmer->phone,
                    $farmer->cni,
                    $farmer->purchase_count,
                    number_format($farmer->total_amount, 0, ',', ' '),
                    $farmer->first_purchase_date ? \Carbon\Carbon::parse($farmer->first_purchase_date)->format('d/m/Y H:i') : '',
                    $farmer->last_purchase_date ? \Carbon\Carbon::parse($farmer->last_purchase_date)->format('d/m/Y H:i') : ''
                ], ';');
            }

            fclose($file);

            return Action::download(
                url("exports/{$filename}"),
                $filename
            );

        } catch (\Exception $e) {
            return Action::danger('Export failed: ' . $e->getMessage());
        }
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [];
    }
}
