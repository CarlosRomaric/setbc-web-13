<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Departement;
use App\Models\Sealed;
use App\Models\Farmer;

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
        $department_dr = $department_obj->delegation_id;
        $departments = Departement::where('delegation_id',$department_dr)->pluck('name')->toArray();
        $farmers = Farmer::whereHas('departement.name', function($query) use($departments) {
            $query->whereIn('name', $departments);
        })->get();

        foreach($departments as $department) 
        {
            (new CreateZipFileFromQuery())->run($farmers, $department, "zip-files/farmers");
        }
    }
}