<?php


namespace App\Console\Commands;


use App\Actions\CreateZipFileFromQuery;
use App\Models\Sealed;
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

        $sealeds = Sealed::query()
            ->whereHas('lot.departement', function($query) use($department) {
                $query->where('name', '=', $department);
            })
            ->get();

        (new CreateZipFileFromQuery())->run($sealeds, $department, "zip-files/sealeds");
    }

}
