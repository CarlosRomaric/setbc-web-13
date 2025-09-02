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
        
        $allFarmers = [];
        $chunkSize = 1000; // Process 1000 farmers at a time
        $totalProcessed = 0;
        
        // Process farmers in chunks to avoid memory issues
        Farmer::whereHas('departementRelation', function ($query) use ($departments) {
            $query->whereIn('name', $departments);
        })->chunk($chunkSize, function ($farmers) use (&$allFarmers, &$totalProcessed) {
            foreach ($farmers as $farmer) {
                $allFarmers[] = $farmer;
                $totalProcessed++;
            }
            
            $this->info("Processed {$totalProcessed} farmers...");
        });
        
        // Use the existing CreateZipFileFromQuery action to create the zip
        (new CreateZipFileFromQuery())->run($allFarmers, $delegationName, "zip-files/farmers");
        $this->info("Farmers of {$delegationName} zipped file was created successfully. Total farmers: {$totalProcessed}");
    }

}
