<?php

namespace App\Console\Commands;

use App\Models\Departement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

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
                $this->info("Department ".$department->name .":");

                if (in_array($type, ['all', 'farmer'])) {
                    Artisan::call('zip:farmer', [
                        '--departement' => $department->name
                    ]);
                }
                $this->info("Farmers of ".$department->name ." has been zipped successfully.");
                gc_collect_cycles();
                sleep(1);
                // if (in_array($type, ['all', 'sealed'])) {
                //     Artisan::call('zip:sealed', [
                //         '--departement' => $department->name
                //     ]);
                // }

                $this->info("Sealeds of ".$department->name ." has been zipped successfully.");
                gc_collect_cycles();
                sleep(1);
            }

            $this->info("The zip files for 'farmers' and 'sealeds' were created successfully.");

        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
        }
    }
}
