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
            abort(400, 'Export key is required');
        }

        // Retrieve export data from cache
        $exportData = Cache::get($exportKey);

        if (!$exportData) {
            abort(404, 'Export request not found or expired');
        }

        // Clear the cache key
        Cache::forget($exportKey);

        // Execute the export job synchronously
        $job = new ExportActivitiesJob(
            $exportData['activity_ids'],
            $exportData['filename'],
            $exportData['include_relations'],
            null // No email needed for direct download
        );

        // Run the job synchronously
        $job->handle();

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
