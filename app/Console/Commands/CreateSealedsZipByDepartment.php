<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Sealed;
use App\Models\Departement;
use Illuminate\Support\Facades\Redis;

use Illuminate\Console\Command;

class CreateSealedsZipByDepartment extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:sealed {--departement= : Specify the department.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create sealeds zip files by department.';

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
	    $sealeds = Sealed::query()
        ->whereHas('lot.departement', function($query) use($departments) {
            $query->whereIn('name', $departments);
        })
        ->orderByDesc('created_at')
	    ->take(200)
        ->get()
        ->each(function($sealed) {
            $sealed->setRelation('purchaseItem', collect([])); // Set purchaseItem as an empty collection
        });
    
        // Now $sealeds contains all Sealed models with purchaseItem as an empty array.
    

        foreach ($departments as $deptName) 
        {
            // Check if the department's zip file already exists in Redis
            if (!Redis::get('zipped:sealed:' . $deptName)) 
            {
                (new CreateZipFileFromQuery())->run($sealeds, $deptName, "zip-files/sealeds");
                Redis::set('zipped:sealed:' . $deptName, true);
                Redis::expire('zipped:sealed:' . $deptName, 3600); // Expires in 1 hour
            }
        }
    }

}
