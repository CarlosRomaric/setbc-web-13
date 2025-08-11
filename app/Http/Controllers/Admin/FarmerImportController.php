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
                Log::error("File upload failed:");
                Log::error("- Error code: " . $file->getError());
                Log::error("- Error message: " . $file->getErrorMessage());
                Log::error("- Max upload size: " . ini_get('upload_max_filesize'));
                Log::error("- Max POST size: " . ini_get('post_max_size'));
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Erreur lors du téléversement du fichier: ' . $file->getErrorMessage()
                ]);
            }
        } else {
            Log::error("No file uploaded in request");
            Log::error("Files in request: ", $request->files->all());
            Log::error("PHP file upload errors: ", $_FILES);
            
            return back()->with([
                'status' => 'error',
                'message' => 'Aucun fichier n\'a été téléversé. Veuillez sélectionner un fichier CSV.'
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
                            array_map('unlink', glob("$tempDir/*"));
                            rmdir($tempDir);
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
                    array_map('unlink', glob("$tempDir/*"));
                    rmdir($tempDir);
                }
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Le fichier n\'est pas lisible. Veuillez vérifier les permissions.'
                ]);
            }
            
            $csv = file($filePath);
            
            if ($csv === false) {
                Log::error("Failed to read file contents");
                
                // Clean up temp directory if it exists
                if ($tempDir && file_exists($tempDir)) {
                    array_map('unlink', glob("$tempDir/*"));
                    rmdir($tempDir);
                }
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Impossible de lire le contenu du fichier CSV.'
                ]);
            }
            
            Log::info("File read successfully, total lines: " . count($csv));
            
            if (count($csv) < 2) {
                Log::warning("CSV file has less than 2 lines (no data rows)");
                
                // Clean up temp directory if it exists
                if ($tempDir && file_exists($tempDir)) {
                    array_map('unlink', glob("$tempDir/*"));
                    rmdir($tempDir);
                }
                
                return back()->with([
                    'status' => 'error',
                    'message' => 'Le fichier CSV est vide ou ne contient pas de données.'
                ]);
            }
            
            // Log first few lines for debugging
            Log::info("First 3 lines of CSV:");
            for ($i = 0; $i < min(3, count($csv)); $i++) {
                Log::info("Line " . ($i + 1) . ": " . substr($csv[$i], 0, 200));
            }
            
            $chunks = array_chunk($csv, 1000);
            Log::info("File split into " . count($chunks) . " chunks of max 1000 lines");
            
            $header = [];
            $batch = Bus::batch([])->dispatch();
            $jobsDispatched = 0;

            foreach ($chunks as $key => $chunk) {
                Log::info("Processing chunk " . ($key + 1) . " with " . count($chunk) . " lines");
                $data = array_map('str_getcsv', $chunk, array_fill(0, count($chunk), ';')); // Explicitly set delimiter

                if ($key == 0) {
                    $header = $data[0];
                    Log::info("CSV Header columns (" . count($header) . "): ", $header);
                    unset($data[0]);
                }

                if (count($data) > 0) {
                    FarmerImportJob::dispatch($data, $request->get('description'))->onQueue('default');
                    $jobsDispatched++;
                    Log::info("Job dispatched for chunk " . ($key + 1));
                }
            }
            
            // Clean up temp directory if it exists
            if ($tempDir && file_exists($tempDir)) {
                array_map('unlink', glob("$tempDir/*"));
                rmdir($tempDir);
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
                array_map('unlink', glob("$tempDir/*"));
                rmdir($tempDir);
            }
            
            return back()->with([
                'status' => 'error',
                'message' => 'Erreur lors du traitement du fichier: ' . $e->getMessage()
            ]);
        }
    }

}
