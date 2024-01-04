<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Delegation;
use Illuminate\Support\Facades\Artisan;

class ZipAllSealedsSeries extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:allSealeds';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'zip all sealeds in series';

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
     * @return int
     */
    public function handle()
    {
        $delegations = Delegation::all();
        foreach ($delegations as $delegation) {
            try {
                $this->info($delegation->delegation_name);
                Artisan::call('zip:series', [
                    '--dr' => $delegation->delegation_name
                ]);
                $this->info("$delegation->delegation_name is zipped successfully");
            } catch (\Throwable $th) {
                
                $this->error("An error occurred while processing $delegation->delegation_name.");
            }

        }
        return 0;
    }
}
