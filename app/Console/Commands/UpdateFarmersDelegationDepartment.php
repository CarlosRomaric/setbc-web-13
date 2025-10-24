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
            '10740300918',
            '10740300919',
            '10740300920',
            '10740300921',
            '10740300922',
            '10740300923',
            '10740300924',
            '10740300925',
            '10740300926',
            '10740300927',
            '10740300928',
            '10740300929',
            '10740300930',
            '10740300931',
            '10740300932',
            '10740300933',
            '10740300934',
            '10740300935',
            '10740300936',
            '10740300937',
            '10740300938',
            '10740300939',
            '10740300940',
            '10740300941',
            '10740300942',
            '10740300943',
            '10740300944',
            '10740300945',
            '10740300946',
            '10740300947',
            '10740300948',
            '10740300949',
            '10740300950',
            '10740300951',
            '10740300952',
            '10740300953',
            '10740300954',
            '10740300955',
            '10740300956',
            '10740300958',
            '10740300959',
            '10740300960',
            '10740300961',
            '10740300962',
            '10740300963',
            '10740300965',
            '10740300966',
            '10740300967',
            '10740300968',
            '10740300969',
            '10740300971',
            '10740300972',
            '10740300973',
            '10740300974',
            '10740300976',
            '10740300977',
            '10740300978',
            '10740300979',
            '10740300980',
            '10740300981',
            '10740300982',
            '10740300983',
            '10740300984',
            '10740300985',
            '10740300986',
            '10740300987',
            '10740300988',
            '10740300990',
            '10740300991',
            '10740300993',
            '10740300994',
            '10740300995',
            '10740300996',
            '10740300997',
            '10740300999',
            '10740301000',
            '10740301001',
            '10740301002',
            '10740301003',
            '10740301004',
            '10740301005',
            '10740301006',
            '10740301008',
            '10740301009',
            '10740301010',
            '10740301012',
            '10740301013',
            '10740301014',
            '10740301015',
            '10740301016',
            '10740301018',
            '10740301019',
            '10740301021',
            '10740301022',
            '10740301023',
            '10740301024',
            '10740301025',
            '10740301026',
            '10740301027',
            '10740301028',
            '10740301029',
            '10740301031',
            '10740301032',
            '10740301033',
            '10740301034',
            '10740301036',
            '10740301037',
            '10740301038',
            '10740301039',
            '10740301040',
            '10740301041',
            '10740301042',
            '10740301044',
            '10740301045',
            '10740301046',
            '10740301048',
            '10740301049',
            '10740301050',
            '10740301051',
            '10740301052',
            '10740301053',
            '10740301054',
            '10740301055',
            '10740301056',
            '10740301057',
            '10740301058',
            '10740301060',
        ];

        $this->info('Starting farmer delegation and department update...');
        $this->info('Total farmers to process: ' . count($codes));

        // Find MAN delegation
        $delegation = Delegation::where('delegation_name', 'LIKE', '%SAN-PEDRO%')->first();

        if (!$delegation) {
            $this->error('SAN-PEDRO delegation not found in the database!');
            $this->warn('Available delegations:');
            Delegation::select('delegation_name')->get()->each(function ($del) {
                $this->line($del->delegation_name);
            });
            return 1;
        }

        $delegationName = $delegation->delegation_name;
        $this->info("Found delegation: {$delegationName}");

        // Find SOUBRE department
        $departement = Departement::where('name', 'LIKE', '%SAN-PEDRO%')->first();

        if (!$departement) {
            $this->warn('SAN-PEDRO department not found in the database!');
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
