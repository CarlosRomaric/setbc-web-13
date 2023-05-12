<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Departement;
use App\Models\Sealed;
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

        if ($department) {
            $farmers = $department->farmers()->get();
            (new CreateZipFileFromQuery())->run($farmers, $department->name, "zip-files/farmers");
        } else {
            (new CreateZipFileFromQuery())->run([], $department->name, "zip-files/farmers");
        }
    }

}
