<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Jobs\ExportActivitiesJob;

class ExportActivitiesController extends Controller
{
    /**
     * Process the export request outside of Nova's transaction context
     * This controller runs completely independent of Nova's action system
     *
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function process(Request $request)
    {
        $exportKey = $request->get('key');

        if (!$exportKey) {
            return response()->json([
                'error' => 'Export key is required',
                'request_params' => $request->all(),
                'url' => $request->fullUrl()
            ], 400);
        }

        // Retrieve export data from file cache (to avoid Redis transaction issues)
        $exportData = Cache::store('file')->get($exportKey);

        if (!$exportData) {
            // Try default cache as fallback
            $exportData = Cache::get($exportKey);

            if (!$exportData) {
                return response()->json([
                    'error' => 'Export request not found or expired',
                    'key' => $exportKey,
                    'message' => 'The export request may have expired. Please try again.'
                ], 404);
            }
        }

        // Clear the cache key
        Cache::store('file')->forget($exportKey);
        Cache::forget($exportKey);

        try {
            // Execute the export job synchronously
            $job = new ExportActivitiesJob(
                $exportData['activity_ids'],
                $exportData['filename'],
                $exportData['include_relations'],
                null // No email needed for direct download
            );

            // Run the job synchronously
            $job->handle();
        } catch (\Exception $e) {
            \Log::error('Export Activities Failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'filename' => $exportData['filename'],
                'activity_count' => count($exportData['activity_ids'])
            ]);

            return response()->json([
                'error' => 'Export failed',
                'message' => $e->getMessage(),
                'filename' => $exportData['filename']
            ], 500);
        }

        // Check if file was created
        $filePath = public_path("exports/{$exportData['filename']}");

        if (!file_exists($filePath)) {
            abort(500, 'Export file was not created successfully');
        }

        // Return the file for download
        return response()->download(
            $filePath,
            $exportData['filename'],
            [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="' . $exportData['filename'] . '"'
            ]
        )->deleteFileAfterSend(false); // Keep file for backup
    }
}
