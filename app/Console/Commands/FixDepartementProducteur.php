<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;
use App\Models\Departement;

class FixDepartementProducteur extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmers:fix';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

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
        $invalid_departement = [];

        $farmers = Farmer::whereNull('departement')->get();
        $departmentList = Departement::pluck('name', 'code_ccc')->toArray();
        foreach($farmers as $farmer)
        {
            $departement_code = substr($farmer->identifier, 2, 2);

            try {
                var_dump( $departmentList[$departement_code]);
            } catch (\Throwable $th) {
                array_push($invalid_departement,$departement_code);
            }

        }

        dd(array_unique($invalid_departement));

        return 0;
    }
}
