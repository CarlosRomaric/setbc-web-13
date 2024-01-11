<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Departement;
use App\Models\Sealed;
use App\Models\Farmer;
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
    
        $farmers = Farmer::whereHas('departement', function($query) use($departments) {
            $query->whereIn('name', $departments);
        })->get();

        $new_farmers = [];

        foreach ($farmers as $key => $farmer) {

            if(!is_null($farmer->matricule_fixed) && $farmer->matricule_fixed <> 'NULL'){
                $obj = $farmer;
                $obj->marticule = $farmer->matricule_fixed;
                array_push($new_farmers,$obj);

            }else{
                array_push($new_farmers, $farmer);
            }
        }

    
        foreach ($departments as $deptName) 
        {
            // Check if the department's zip file already exists in Redis
            if (!Redis::get('zipped:' . $deptName)) 
            {
                (new CreateZipFileFromQuery())->run($new_farmers, $deptName, "zip-files/farmers");
                // Set a Redis key to indicate completion of zipping
                Redis::set('zipped:' . $deptName, true);
                // Optionally, set an expiration time for the key
                Redis::expire('zipped:' . $deptName, 3600); // Expires in 1 hour
            }
        }
        
    }
    
}