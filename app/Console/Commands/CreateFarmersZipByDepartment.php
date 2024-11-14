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

        $farmers = Farmer::whereHas('departementRelation', function ($query) use ($departments) {
            $query->whereIn('name', $departments);
        })->get();

        $dr = Delegation::where('identifier', $departmentDr)->get()->first();
        $delegationName = $dr->delegation_name;
        (new CreateZipFileFromQuery())->run($farmers, $delegationName, "zip-files/farmers");
        $this->info("Farmers of $delegationName zipped file was created successfully.");
    }

}
