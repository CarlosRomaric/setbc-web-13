<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Models\FarmerSyncJob;
use Illuminate\Support\Facades\Log;

class FarmerSyncController extends Controller
{
    /**
     * Upload CSV file and initiate farmer sync
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        // TODO: Temporary debug logging - remove after resolving CSV MIME type issue
        if ($request->hasFile('file')) {
            $uploadedFile = $request->file('file');
            Log::info('FarmerSync upload debug', [
                'getMimeType'              => $uploadedFile->getMimeType(),        // PHP finfo detection
                'getClientOriginalExtension' => $uploadedFile->getClientOriginalExtension(), // Extension from filename
                'getClientMimeType'        => $uploadedFile->getClientMimeType(), // Content-Type sent by client
                'getSize'                  => $uploadedFile->getSize(),           // File size in bytes
                'getClientOriginalName'    => $uploadedFile->getClientOriginalName(),
            ]);
        } else {
            // Dig deeper: file key exists in allFiles but hasFile() is false
            // This means PHP received the part but it's not a valid UploadedFile
            $rawFile = $request->file('file');
            $filesGlobal = $_FILES['file'] ?? null;
            Log::warning('FarmerSync upload: no valid file in request', [
                'hasFile'      => $request->hasFile('file'),
                'allFiles'     => array_keys($request->allFiles()),
                'contentType'  => $request->header('Content-Type'),
                'rawFileClass' => $rawFile ? get_class($rawFile) : null,
                'rawFileValid' => $rawFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $rawFile->isValid() : null,
                'rawFileError' => $rawFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $rawFile->getError() : null,
                'rawFileErrorMessage' => $rawFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $rawFile->getErrorMessage() : null,
                'rawFileTmpName' => $rawFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $rawFile->getPathname() : null,
                'rawFileOrigName' => $rawFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $rawFile->getClientOriginalName() : null,
                'phpFilesGlobal' => $filesGlobal,
                'phpFileError'   => $filesGlobal['error'] ?? null,
                'uploadMaxFilesize' => ini_get('upload_max_filesize'),
                'postMaxSize'       => ini_get('post_max_size'),
            ]);
        }

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel,application/octet-stream|max:512000', // Max 500MB
            'chunk_size' => 'nullable|integer|min:100|max:10000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $file = $request->file('file');
            $chunkSize = $request->input('chunk_size', 1000);

            // Generate unique filename
            $fileName = 'farmer_sync_' . time() . '_' . uniqid() . '.csv';
            $filePath = $file->storeAs('farmer-sync', $fileName);

            // Get the full path
            $fullPath = storage_path('app/' . $filePath);

            // Validate CSV structure by reading first line
            $handle = fopen($fullPath, 'r');
            if ($handle === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to read uploaded file'
                ], 500);
            }

            $header = fgetcsv($handle, 1000, ';');
            fclose($handle);

            if ($header === false) {
                Storage::delete($filePath);
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid CSV format. Unable to read header row.'
                ], 400);
            }

            // Expected columns in the CSV
            $requiredColumns = ['matricule', 'lastname', 'firstname', 'mobile_phone'];
            $missingColumns = array_diff($requiredColumns, $header);

            if (!empty($missingColumns)) {
                Storage::delete($filePath);
                return response()->json([
                    'success' => false,
                    'message' => 'Missing required columns: ' . implode(', ', $missingColumns)
                ], 400);
            }

            // Run the sync command in the background
            Artisan::call('farmers:sync', [
                'file' => $fullPath,
                '--chunk-size' => $chunkSize
            ]);

            // Get the output to extract the sync job ID
            $output = Artisan::output();

            // Parse the sync job ID from the output
            preg_match('/Created sync job with ID: (\d+)/', $output, $matches);
            $syncJobId = $matches[1] ?? null;

            if (!$syncJobId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to create sync job',
                    'output' => $output
                ], 500);
            }

            $syncJob = FarmerSyncJob::find($syncJobId);

            return response()->json([
                'success' => true,
                'message' => 'File uploaded successfully and sync initiated',
                'data' => [
                    'sync_job_id' => $syncJobId,
                    'file_path' => $filePath,
                    'chunk_size' => $chunkSize,
                    'total_rows' => $syncJob->total_rows,
                    'status' => $syncJob->status,
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error uploading file: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get sync job status
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function status($id)
    {
        $syncJob = FarmerSyncJob::find($id);

        if (!$syncJob) {
            return response()->json([
                'success' => false,
                'message' => 'Sync job not found'
            ], 404);
        }

        $progress = $syncJob->total_rows > 0
            ? round(($syncJob->processed_rows + $syncJob->failed_rows) / $syncJob->total_rows * 100, 2)
            : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $syncJob->id,
                'status' => $syncJob->status,
                'total_rows' => $syncJob->total_rows,
                'processed_rows' => $syncJob->processed_rows,
                'failed_rows' => $syncJob->failed_rows,
                'progress_percentage' => $progress,
                'started_at' => $syncJob->started_at,
                'completed_at' => $syncJob->completed_at,
                'errors' => $syncJob->errors ? json_decode($syncJob->errors, true) : null,
                'file_path' => $syncJob->file_path,
            ]
        ], 200);
    }

    /**
     * List all sync jobs
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function list(Request $request)
    {
        $perPage = $request->input('per_page', 15);
        $status = $request->input('status');

        $query = FarmerSyncJob::orderBy('created_at', 'desc');

        if ($status) {
            $query->where('status', $status);
        }

        $syncJobs = $query->paginate($perPage);

        $syncJobs->getCollection()->transform(function ($job) {
            $progress = $job->total_rows > 0
                ? round(($job->processed_rows + $job->failed_rows) / $job->total_rows * 100, 2)
                : 0;

            return [
                'id' => $job->id,
                'status' => $job->status,
                'total_rows' => $job->total_rows,
                'processed_rows' => $job->processed_rows,
                'failed_rows' => $job->failed_rows,
                'progress_percentage' => $progress,
                'started_at' => $job->started_at,
                'completed_at' => $job->completed_at,
                'file_path' => basename($job->file_path),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $syncJobs
        ], 200);
    }

    /**
     * Cancel a running sync job
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancel($id)
    {
        $syncJob = FarmerSyncJob::find($id);

        if (!$syncJob) {
            return response()->json([
                'success' => false,
                'message' => 'Sync job not found'
            ], 404);
        }

        if ($syncJob->status === 'completed') {
            return response()->json([
                'success' => false,
                'message' => 'Cannot cancel a completed sync job'
            ], 400);
        }

        $syncJob->status = 'cancelled';
        $syncJob->save();

        return response()->json([
            'success' => true,
            'message' => 'Sync job cancelled successfully'
        ], 200);
    }

    /**
     * Delete a sync job and its associated file
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $syncJob = FarmerSyncJob::find($id);

        if (!$syncJob) {
            return response()->json([
                'success' => false,
                'message' => 'Sync job not found'
            ], 404);
        }

        // Delete the file if it exists
        if ($syncJob->file_path && file_exists($syncJob->file_path)) {
            $relativePath = str_replace(storage_path('app/'), '', $syncJob->file_path);
            Storage::delete($relativePath);
        }

        $syncJob->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sync job deleted successfully'
        ], 200);
    }
}
