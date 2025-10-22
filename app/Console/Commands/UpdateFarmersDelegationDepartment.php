<?php

namespace App\Console\Commands;

use App\Models\Farmer;
use App\Models\Delegation;
use App\Models\Departement;
use Illuminate\Console\Command;

class UpdateFarmersDelegationDepartment extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmers:update-delegation-department';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update delegation and department to SOUBRE for specific farmers';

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
        $codes = [
            '06820103708',
            '06820105087',
            '06820103830',
            '06820103663',
            '06820103838',
            '06820103736',
            '06820103673',
            '06820103776',
            '06820103811',
            '06820104107',
            '06820103831',
            '06820103767',
            '06820102167',
        ];

        $this->info('Starting farmer delegation and department update...');
        $this->info('Total farmers to process: ' . count($codes));

        // Find SOUBRE delegation
        $delegation = Delegation::where('delegation_name', 'LIKE', '%SOUBRE%')->first();

        if (!$delegation) {
            $this->error('SOUBRE delegation not found in the database!');
            $this->warn('Available delegations:');
            Delegation::select('delegation_name')->get()->each(function ($del) {
                $this->line($del->delegation_name);
            });
            return 1;
        }

        $delegationName = $delegation->delegation_name;
        $this->info("Found delegation: {$delegationName}");

        // Find SOUBRE department
        $departement = Departement::where('name', 'LIKE', '%SOUBRE%')->first();

        if (!$departement) {
            $this->warn('SOUBRE department not found in the database!');
            $this->warn('Will only update delegation field.');
        } else {
            $this->info("Found department: {$departement->name}");
        }

        $updated = 0;
        $notFound = 0;
        $errors = [];

        $progressBar = $this->output->createProgressBar(count($codes));
        $progressBar->start();

        foreach ($codes as $code) {
            try {
                $farmer = Farmer::where('identifier', $code)->first();

                if ($farmer) {
                    $farmer->delegation = $delegationName;

                    if ($departement) {
                        $farmer->departement = $departement->name;
                    }

                    $farmer->save();
                    $updated++;
                } else {
                    $notFound++;
                    $errors[] = "Farmer not found: {$code}";
                }
            } catch (\Throwable $th) {
                $errors[] = "Error updating {$code}: " . $th->getMessage();
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->info("Update completed!");
        $this->info("Successfully updated: {$updated} farmers");

        if ($notFound > 0) {
            $this->warn("Farmers not found: {$notFound}");
        }

        if (!empty($errors)) {
            $this->newLine();
            $this->error('Errors encountered:');
            foreach ($errors as $error) {
                $this->line($error);
            }
        }

        return 0;
    }
}
