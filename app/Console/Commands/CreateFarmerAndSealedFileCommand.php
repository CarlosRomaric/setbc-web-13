<?php

namespace App\Console\Commands;

use App\Models\Delegation;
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
        $delegations = Delegation::all();

        $type = $this->option('type');

        try {
            foreach ($delegations as $delegation) {
                $this->info("Department ".$delegation->delegation_name .":");

                if (in_array($type, ['all', 'farmer'])) {
                    Artisan::call('zip:farmer', [
                        '--departement' => $delegation->delegation_name
                    ]);
                }
                $this->info("Farmers of ".$delegation->delegation_name ." has been zipped successfully.");
            }

            $this->info("The zip files for 'farmers' and 'sealeds' were created successfully.");

        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
        }
    }
}

