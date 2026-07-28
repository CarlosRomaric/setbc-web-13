<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Departement;
use App\Models\Sealed;
use App\Models\Farmer;
use App\Models\Delegation;
use Illuminate\Support\Facades\Redis;
use Illuminate\Console\Command;
class CreateFarmersZipByDepartment extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:farmer {--departement= : Specify the department.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create farmers zip files by department.';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {
        $department = Departement::whereName($this->option('departement'))->first();
        $departmentDr = $department->delegation_id;
        $departments = Departement::where('delegation_id', $departmentDr)->pluck('name')->toArray();

        $dr = Delegation::where('identifier', $departmentDr)->get()->first();
        $delegationName = $dr->delegation_name;

        // Create temporary JSON file
        $tempJsonFile = storage_path("temp_farmers_{$delegationName}.json");
        $file = fopen($tempJsonFile, 'w');
        fwrite($file, '[');

        $isFirst = true;
        $chunkSize = 1000; // Larger chunk size for better performance
        $totalProcessed = 0;

        // Use chunkById instead of chunk to avoid OFFSET performance issues
        // chunkById uses WHERE id > ? which is much faster for large datasets
        try {
            Farmer::whereHas('departementRelation', function ($query) use ($departments) {
                $query->whereIn('name', $departments);
            })
            // Numéro Mobile Money actif chargé en amont : une seule requête par lot,
            // pas une par producteur, pour l'ajout du receiver_reference plus bas.
            ->with('activeMobileMoneyNumber')
            ->orderBy('id') // Required for chunkById
            ->chunkById($chunkSize, function ($farmers) use ($file, &$isFirst, &$totalProcessed) {
                foreach ($farmers as $farmer) {
                    if (!$isFirst) {
                        fwrite($file, ',');
                    }
                    // Représentation d'archive : le producteur + son receiver_reference
                    // (numéro Mobile Money actif). Voir Farmer::toArchiveArray().
                    fwrite($file, json_encode($farmer->toArchiveArray()));
                    $isFirst = false;
                    $totalProcessed++;
                }

                $this->info("Processed {$totalProcessed} farmers...");

                // Free memory after each chunk
                unset($farmers);

                // Optional: Add a small delay to prevent overwhelming the database
                usleep(10000); // 10ms delay between chunks
            }, 'id');

            fwrite($file, ']');
            fclose($file);

            // Create zip file directly from the JSON file without loading into memory
            $zip = new \ZipArchive();
            $zipFileName = "{$delegationName}.zip";
            $zipFilePath = storage_path($zipFileName);

            if ($zip->open($zipFilePath, \ZipArchive::CREATE) === TRUE) {
                // Add the JSON file to the zip
                $zip->addFile($tempJsonFile, "{$delegationName}.json");
                $zip->close();

                // Store in Laravel storage
                \Illuminate\Support\Facades\Storage::put("zip-files/farmers/{$zipFileName}", file_get_contents($zipFilePath));

                // Clean up temporary files
                unlink($tempJsonFile);
                unlink($zipFilePath);

                $this->info("Farmers of {$delegationName} zipped file was created successfully. Total farmers: {$totalProcessed}");
            } else {
                $this->error("Failed to create zip file.");
                if (file_exists($tempJsonFile)) {
                    unlink($tempJsonFile);
                }
            }
        } catch (\Exception $e) {
            // Clean up on error
            if (isset($file) && is_resource($file)) {
                fclose($file);
            }
            if (file_exists($tempJsonFile)) {
                unlink($tempJsonFile);
            }

            $this->error("Error processing farmers: " . $e->getMessage());
            throw $e;
        }
    }

}
