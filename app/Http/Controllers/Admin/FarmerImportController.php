<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\FarmerImportJob;
use App\Models\Farmer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Log;
use Throwable;
use ZipArchive;

class FarmerImportController extends Controller
{

    public $data;
    public $headers;
    public $currentItem;
    public $inserted = [];
    public $errors = [];
    
    /**
     * Convert PHP size string to bytes
     * @param string $size
     * @return int
     */
    private function convertToBytes($size)
    {
        $size = trim($size);
        $last = strtolower($size[strlen($size)-1]);
        $size = (int) $size;
        
        switch($last) {
            case 'g':
                $size *= 1024;
            case 'm':
                $size *= 1024;
            case 'k':
                $size *= 1024;
        }
        
        return $size;
    }

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('PRODUCTEUR IMPORTATION');

        $farmers = Farmer::query()
            ->groupBy('delegation')
            ->select('delegation', DB::raw('count(*) as total'))
            ->orderBy('delegation')
            ->get();

        return view('backend.farmer-import.index', compact('farmers'));
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     * @throws ValidationException|Throwable
     */
    public function create(Request $request)
    {
        Log::info("========== FARMER IMPORT START ==========");
        Log::info("Request method: " . $request->method());
        Log::info("Request headers: ", $request->headers->all());
        Log::info("Request all data: ", $request->all());
        
        // Log file upload details
        if ($request->hasFile('csv')) {
            $file = $request->file('csv');
            Log::info("File upload detected:");
            Log::info("- Original name: " . $file->getClientOriginalName());
            Log::info("- MIME type: " . $file->getClientMimeType());
            Log::info("- Size: " . $file->getSize() . " bytes");
            Log::info("- Extension: " . $file->getClientOriginalExtension());
            Log::info("- Is valid: " . ($file->isValid() ? 'Yes' : 'No'));
            
            if (!$file->isValid()) {
                $errorCode = $file->getError();
                $errorMessage = $file->getErrorMessage();
                
                // Get PHP configuration limits
                $maxUpload = ini_get('upload_max_filesize');
                $maxPost = ini_get('post_max_size');
                
                Log::error("File upload failed:");
                Log::error("- Error code: " . $errorCode);
                Log::error("- Error message: " . $errorMessage);
                Log::error("- Attempted file size: " . number_format($file->getSize() / 1048576, 2) . " MB");
                Log::error("- Max upload size (upload_max_filesize): " . $maxUpload);
                Log::error("- Max POST size (post_max_size): " . $maxPost);
                
                // Provide user-friendly error messages based on error code
                $userMessage = match($errorCode) {
                    UPLOAD_ERR_INI_SIZE => "Le fichier dépasse la taille maximale autorisée par le serveur ({$maxUpload}). Veuillez contacter l'administrateur pour augmenter cette limite.",
                    UPLOAD_ERR_FORM_SIZE => "Le fichier dépasse la taille maximale autorisée par le formulaire.",
                    UPLOAD_ERR_PARTIAL => "Le fichier n'a été que partiellement téléversé. Veuillez réessayer.",
                    UPLOAD_ERR_NO_FILE => "Aucun fichier n'a été téléversé.",
                    UPLOAD_ERR_NO_TMP_DIR => "Dossier temporaire manquant sur le serveur.",
                    UPLOAD_ERR_CANT_WRITE => "Échec de l'écriture du fichier sur le disque. Cela peut être dû à un manque d'espace disque ou des problèmes de permissions.",
                    UPLOAD_ERR_EXTENSION => "Une extension PHP a arrêté le téléversement du fichier.",
                    default => "Erreur lors du téléversement: " . $errorMessage
                };
                
                return back()->with([
                    'status' => 'error',
                    'message' => $userMessage
                ]);
            }
        } else {
            Log::error("No file uploaded in request");
            Log::error("Files in request: ", $request->files->all());
            Log::error("PHP file upload errors: ", $_FILES);
            
            // Check if there was an upload error in $_FILES
            $uploadError = null;
            $uploadErrorCode = null;
            if (isset($_FILES['csv']) && isset($_FILES['csv']['error'])) {
                $uploadErrorCode = $_FILES['csv']['error'];
                $maxUpload = ini_get('upload_max_filesize');
                $maxPost = ini_get('post_max_size');
                
                Log::error("PHP upload error code: " . $uploadErrorCode);
                Log::error("Max upload size: " . $maxUpload);
                Log::error("Max POST size: " . $maxPost);
                
                $uploadError = match($uploadErrorCode) {
                    1 => "Le fichier dépasse la taille maximale autorisée par le serveur (upload_max_filesize: {$maxUpload}). Veuillez contacter l'administrateur système pour augmenter cette limite ou utiliser un fichier plus petit.",
                    2 => "Le fichier dépasse la taille maximale autorisée par le formulaire.",
                    3 => "Le fichier n'a été que partiellement téléversé. Veuillez réessayer.",
                    4 => "Aucun fichier n'a été sélectionné.",
                    6 => "Dossier temporaire manquant sur le serveur. Veuillez contacter l'administrateur.",
                    7 => "Échec de l'écriture du fichier sur le disque. Cela peut être dû à un manque d'espace disque ou des problèmes de permissions. Veuillez contacter l'administrateur.",
                    8 => "Une extension PHP a arrêté le téléversement du fichier.",
                    default => "Erreur de téléversement (code: {$uploadErrorCode})"
                };
            }
            
            // Check if content length exceeds post_max_size
            $contentLength = $request->server('CONTENT_LENGTH');
            $maxPostSize = $this->convertToBytes(ini_get('post_max_size'));
            
            if ($contentLength > $maxPostSize) {
                Log::error("Content length ({$contentLength} bytes) exceeds post_max_size ({$maxPostSize} bytes)");
                $uploadError = "Le fichier dépasse la taille maximale autorisée (post_max_size: " . ini_get('post_max_size') . "). Veuillez utiliser un fichier plus petit ou contacter l'administrateur pour augmenter cette limite.";
            }
            
            return back()->with([
                'status' => 'error',
                'message' => $uploadError ?: 'Aucun fichier n\'a été téléversé. Veuillez sélectionner un fichier CSV ou ZIP.'
            ]);
        }

        try {
            $this->validate($request, [
                'description' => 'required',
                'csv' => 'required|file|mimes:csv,txt,zip|max:51200', // Added zip support and increased to 50MB
            ]);
        } catch (ValidationException $e) {
            Log::error("Validation failed: ", $e->errors());
            throw $e;
        }

        try {
            $uploadedFile = $request->file('csv');
            $extension = strtolower($uploadedFile->getClientOriginalExtension());
            Log::info("File extension: " . $extension);
            
            $filePath = null;
            $tempDir = null;
            
            // Handle ZIP file extraction
            if ($extension === 'zip') {
                Log::info("Processing ZIP file");
                
                // Create a temporary directory for extraction
                $tempDir = storage_path('app/temp/' . uniqid('import_'));
                if (!file_exists($tempDir)) {
                    mkdir($tempDir, 0755, true);
                }
                Log::info("Created temp directory: " . $tempDir);
                
                // Extract ZIP file
                $zip = new ZipArchive();
                $zipPath = $uploadedFile->getRealPath();
                
                if ($zip->open($zipPath) === TRUE) {
                    Log::info("ZIP file opened successfully, number of files: " . $zip->numFiles);
                    
                    // Extract all files
                    $zip->extractTo($tempDir);
                    
                    // Find the first CSV file
                    $csvFound = false;
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $filename = $zip->getNameIndex($i);
                        Log::info("Found file in ZIP: " . $filename);
                        
                        // Check if it's a CSV file (not in a subdirectory like __MACOSX)
                        if (!str_contains($filename, '__MACOSX') && 
                            !str_contains($filename, '.DS_Store') &&
                            (str_ends_with(strtolower($filename), '.csv') || str_ends_with(strtolower($filename), '.txt'))) {
                            $filePath = $tempDir . '/' . $filename;
                            if (file_exists($filePath)) {
                                $csvFound = true;
                                Log::info("Using CSV file from ZIP: " . $filename);
                                break;
                            }
                        }
                    }
                    
                    $zip->close();
                    
                    if (!$csvFound) {
                        // Clean up temp directory
                        if ($tempDir && file_exists($tempDir)) {
                            $this->cleanupTempDirectory($tempDir);
                        }
                        
                        Log::error("No CSV file found in ZIP archive");
                        return back()->with([
                            'status' => 'error',
                            'message' => 'Aucun fichier CSV trouvé dans l\'archive ZIP.'
                        ]);
                    }
                } else {
                    Log::error("Failed to open ZIP file");
                    return back()->with([
                        'status' => 'error',
                        'message' => 'Impossible d\'ouvrir l\'archive ZIP.'
                    ]);
                }
            } else {
                // Handle regular CSV file
                $filePath = $uploadedFile->getRealPath();
                Log::info("Processing regular CSV file from path: " . $filePath);
            }
            
            // Check if file is readable
            if (!is_readable($filePath)) {
                Log::error("File is not readable: " . $filePath);
                
                // Clean up temp directory if it exists
                if ($tempDir && file_exists($tempDir)) {
                    $this->cleanupTempDirectory($tempDir);
                }
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Le fichier n\'est pas lisible. Veuillez vérifier les permissions.'
                ]);
            }
            
            // Open file for streaming instead of loading entire file into memory
            $handle = fopen($filePath, 'r');
            
            if ($handle === false) {
                Log::error("Failed to open file for reading");
                
                // Clean up temp directory if it exists
                if ($tempDir && file_exists($tempDir)) {
                    $this->cleanupTempDirectory($tempDir);
                }
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Impossible de lire le contenu du fichier CSV.'
                ]);
            }
            
            // Count total lines first (memory efficient way)
            $totalLines = 0;
            while (!feof($handle)) {
                fgets($handle);
                $totalLines++;
            }
            rewind($handle); // Reset file pointer to beginning
            
            Log::info("File has total lines: " . $totalLines);
            
            if ($totalLines < 2) {
                Log::warning("CSV file has less than 2 lines (no data rows)");
                fclose($handle);
                
                // Clean up temp directory if it exists
                if ($tempDir && file_exists($tempDir)) {
                    $this->cleanupTempDirectory($tempDir);
                }
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Le fichier CSV est vide ou ne contient pas de données.'
                ]);
            }
            
            // Log first few lines for debugging
            Log::info("First 3 lines of CSV:");
            for ($i = 0; $i < min(3, $totalLines); $i++) {
                $line = fgets($handle);
                Log::info("Line " . ($i + 1) . ": " . substr($line, 0, 200));
            }
            rewind($handle); // Reset file pointer again
            
            $header = [];
            $batch = Bus::batch([])->dispatch();
            $jobsDispatched = 0;
            $chunk = [];
            $chunkSize = 100; // Reduced from 1000 to 100 to prevent memory issues
            $lineNumber = 0;
            $chunkNumber = 0;
            
            // Process file in chunks
            while (($line = fgets($handle)) !== false) {
                $lineNumber++;
                
                // Skip empty lines
                if (trim($line) === '') {
                    continue;
                }
                
                $chunk[] = $line;
                
                // Process chunk when it reaches the size limit or at end of file
                if (count($chunk) >= $chunkSize || feof($handle)) {
                    $chunkNumber++;
                    Log::info("Processing chunk " . $chunkNumber . " with " . count($chunk) . " lines");
                    
                    // Parse CSV data - detect delimiter
                    $data = array_map(function($row) {
                        // Detect delimiter by checking which one gives more columns
                        $semicolon_parse = str_getcsv($row, ';');
                        $comma_parse = str_getcsv($row, ',');
                        
                        // Use the delimiter that produces more columns (better parsing)
                        if (count($comma_parse) > count($semicolon_parse)) {
                            $parsed = $comma_parse;
                            Log::info("Using comma delimiter for row");
                        } else {
                            $parsed = $semicolon_parse;
                            Log::info("Using semicolon delimiter for row");
                        }
                        
                        Log::info("Parsed CSV row: " . json_encode($parsed));
                        return $parsed;
                    }, $chunk);
                    
                    Log::info("Chunk data structure after parsing:");
                    Log::info("Data is array: " . (is_array($data) ? 'Yes' : 'No'));
                    Log::info("Data count: " . count($data));
                    if (count($data) > 0) {
                        Log::info("First item type: " . gettype($data[0]));
                        Log::info("First item is array: " . (is_array($data[0]) ? 'Yes' : 'No'));
                        if (is_array($data[0])) {
                            Log::info("First item count: " . count($data[0]));
                            Log::info("First item sample: " . json_encode(array_slice($data[0], 0, 10)));
                        }
                    }
                    
                    if ($chunkNumber == 1) {
                        // First chunk contains header
                        $header = $data[0];
                        Log::info("CSV Header columns (" . count($header) . "): ", $header);
                        unset($data[0]); // Remove header from data
                        Log::info("After removing header, data count: " . count($data));
                    }
                    
                    if (count($data) > 0) {
                        FarmerImportJob::dispatch($data, $request->get('description'))->onQueue('default');
                        $jobsDispatched++;
                        Log::info("Job dispatched for chunk " . $chunkNumber);
                    }
                    
                    // Clear chunk for next iteration
                    $chunk = [];
                }
            }
            
            fclose($handle);
            
            // Clean up temp directory if it exists
            if ($tempDir && file_exists($tempDir)) {
                $this->cleanupTempDirectory($tempDir);
                Log::info("Cleaned up temp directory: " . $tempDir);
            }
            
            Log::info("Total jobs dispatched: " . $jobsDispatched);
            Log::info("========== FARMER IMPORT END ==========");

            return back()->with([
                'status' => 'success',
                'message' => 'Importation en cours (' . $jobsDispatched . ' lots à traiter). Vous recevrez le rapport par email une fois l\'importation terminée.'
            ]);
            
        } catch (\Exception $e) {
            Log::error("Exception during file processing: " . $e->getMessage());
            Log::error("Exception trace: " . $e->getTraceAsString());
            
            // Clean up temp directory if it exists
            if (isset($tempDir) && $tempDir && file_exists($tempDir)) {
                $this->cleanupTempDirectory($tempDir);
            }
            
            return back()->with([
                'status' => 'error',
                'message' => 'Erreur lors du traitement du fichier: ' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * Recursively clean up temporary directory
     * @param string $dir
     */
    private function cleanupTempDirectory($dir)
    {
        try {
            if (!is_dir($dir)) {
                return;
            }
            
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            
            foreach ($files as $fileinfo) {
                try {
                    $filePath = $fileinfo->getRealPath();
                    if ($fileinfo->isDir()) {
                        // Try to remove directory, ignore permission errors
                        @rmdir($filePath);
                    } else {
                        // Try to remove file, ignore permission errors
                        @unlink($filePath);
                    }
                } catch (\Exception $e) {
                    // Log but continue with cleanup
                    Log::warning("Failed to delete: " . $fileinfo->getRealPath() . " - " . $e->getMessage());
                }
            }
            
            // Try to remove the main directory
            @rmdir($dir);
            
        } catch (\Exception $e) {
            Log::error("Failed to cleanup temp directory: " . $dir . " - " . $e->getMessage());
        }
    }

}
