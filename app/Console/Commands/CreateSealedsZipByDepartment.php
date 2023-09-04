<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Sealed;
use App\Models\Departement;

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
        $department = $this->option('departement');

        $department_obj = Departement::where('name',$department)->get()->first();
        $department_dr = $department_obj->delegation_id;
        $departments = Departement::where('delegation_id',$department_dr)->pluck('name')->toArray();

        $sealeds = Sealed::query()
        ->whereHas('lot.departement', function($query) use($departments) {
            $query->whereIn('name', $departments);
        })->with('purchaseItem','purchaseItem.purchase')
        ->get();

        foreach($departments as $department)
        {
            (new CreateZipFileFromQuery())->run($sealeds, $department, "zip-files/sealeds");
        }

    }

}
