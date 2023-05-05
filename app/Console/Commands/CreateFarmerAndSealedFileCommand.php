<?php

namespace App\Console\Commands;

use App\Actions\CreateZipFileFromQuery;
use App\Models\Departement;
use App\Models\Sealed;
use Illuminate\Console\Command;

class CreateFarmerAndSealedFileCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:create {--type=all : Specify if you want to create farmers zip file or sealeds zip file.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create farmers and sealeds zip files by departments.';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     */
    public function handle()
    {
        // Get all departments
        $departments = Departement::query()
            ->whereNotNull('name')
            ->get();

        $type = $this->option('type');

        try {
            foreach ($departments as $department) {
                if (in_array($type, ['all', 'farmer'])) {
                    $farmers = $department->farmers()->get();
                    (new CreateZipFileFromQuery())->run($farmers, $department->name, "zip-files/farmers");
                }

                if (in_array($type, ['all', 'sealed'])) {
                    $sealeds = Sealed::query()
                        ->whereHas('lot.departement', function($query) use($department) {
                            $query->where('name', '=', $department->name);
                        })
                        ->get();
                    (new CreateZipFileFromQuery())->run($sealeds, $department->name, "zip-files/sealeds");
                }
            }

            $this->info("The zip files for 'farmers' and 'sealeds' were created successfully.");

        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
        }
    }
}
