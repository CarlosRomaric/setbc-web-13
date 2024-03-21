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

	    $test_sealeds = Sealed::where('lot_id','7d751935-57ac-4818-ad21-ee5058f341a0')->get()
        ->each(function($sealed) {
                $sealed->setRelation('purchaseItem', collect([])); // Set purchaseItem as an empty collection
         });
        
        if($departmentDr=="08")
        {
            $duekoue_sealeds = Sealed::where("code",">","08232400540033")->where("code","<","08232400677000")->get();
        }
        



        $old_sealeds =Sealed::query()->where('created_at','<=','2023-11-31')
            ->whereHas('lot.departement', function($query) use($departments) {
                $query->whereIn('name', $departments);
            })
            ->get()
            ->each(function($sealed) {
                $sealed->setRelation('purchaseItem', collect([])); // Set purchaseItem as an empty collection
            });

	$old_sealeds = $old_sealeds->merge($test_sealeds);

        $sealeds = Sealed::query()->where('code','like',$departmentDr.'232400%')
            ->whereHas('lot.departement', function($query) use($departments) {
                $query->whereIn('name', $departments);
            })
	->orderBy('code', 'asc') 
        ->take(1)
            ->get()
            ->each(function($sealed) {
                $sealed->setRelation('purchaseItem', collect([])); // Set purchaseItem as an empty collection
            });
        
        $sealeds = $sealeds->merge($old_sealeds);

        if($departmentDr=="08")
        {
            $duekoue_sealeds = Sealed::where("code",">","08232400540033")->where("code","<","08232400677000")->get();
            $sealeds = $sealeds->merge($duekoue_sealeds);
        }
    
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