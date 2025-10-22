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
            '09350106269',
            '09350106386',
            '09350106410',
            '09350106336',
            '09350106262',
            '09350106250',
            '09350106272',
            '09350106260',
            '09350106380',
            '09350106285',
            '09350106391',
            '09350106405',
            '09350106300',
            '09350106334',
            '09350106301',
            '09350106407',
            '09350106251',
            '09350106295',
            '09350106289',
            '09350106406',
            '09350106296',
            '09350106293',
            '09350106290',
            '09350106271',
            '09350106335',
            '09350106279',
            '09350106259',
            '09350106302',
            '09350106377',
            '09350106280',
            '09350106337',
            '09350106291',
            '09350106268',
            '09350106454',
            '09350106420',
            '09350106417',
            '09350106421',
            '09350106424',
            '09350106425',
            '09350106422',
            '09350106448',
            '09350106414',
            '09350106416',
            '09350106415',
            '09350106413',
            '09350106452',
            '09350106419',
            '09350106444',
            '09350106426',
            '09350106450',
            '09350106423',
            '09350106449',
            '09350106435',
            '09350106418',
            '09350106311',
            '09350106270',
            '09350106553',
            '09350106606',
            '09350106555',
            '09350106609',
            '09350106573',
            '09350106545',
            '09350106582',
            '09350106552',
            '09350106467',
            '09350106461',
            '09350106585',
            '09350106556',
            '09350106482',
            '09350106484',
            '09350106558',
            '09350106605',
            '09350106534',
            '09350106475',
            '09350106608',
            '09350106491',
            '09350106595',
            '09350106599',
            '09350106504',
            '09350106535',
            '09350106564',
            '09350106607',
            '09350106531',
            '09350106544',
            '09350106570',
            '09350106591',
            '09350106589',
            '09350106588',
            '09350106569',
            '09350106511',
            '09350106566',
            '09350106600',
            '09350106593',
            '09350106598',
            '09350106551',
            '09350106563',
            '09350106495',
            '09350106567',
            '09350106568',
            '09350106565',
            '09350106542',
            '09350106533',
            '09350106578',
            '09350106537',
            '09350106561',
            '09350106583',
            '09350106540',
            '09350106590',
            '09350106476',
            '09350106477',
            '09350106572',
            '09350106468',
            '09350106574',
            '09350106557',
            '09350106498',
            '09350106502',
            '09350106513',
            '09350106539',
            '09350106514',
            '09350106536',
            '09350106541',
            '09350106494',
            '09350106584',
            '09350106459',
            '09350106508',
            '09350106481',
            '09350106529',
            '09350106470',
            '09350106520',
            '09350106521',
            '09350106560',
            '09350106596',
            '09350106493',
            '09350106547',
            '09350106525',
            '09350106510',
            '09350106527',
            '09350106455',
            '09350106404',
            '09350106299',
            '09350106357',
            '09350106453',
            '09350106601',
            '09350106524',
            '09350106499',
            '09350106503',
            '09350106554',
            '09350205663',
            '09640106981',
            '09640106946',
            '09350106358',
            '09640106956',
            '09640106957',
            '09640106959',
            '09640106942',
            '09640106977',
            '09640106970',
            '09640106974',
            '09640106975',
            '09640106936',
            '09640106963',
            '09640106938',
            '09350106447',
            '09350205715',
            '09350205707',
            '09350205711',
            '09350205718',
            '09350205714',
            '09350205716',
            '09350205666',
            '09350205693',
            '09350205701',
            '09350205702',
            '09350205703',
            '09350205706',
            '09350205697',
            '09350205694',
            '09350205695',
        ];

        $this->info('Starting farmer delegation and department update...');
        $this->info('Total farmers to process: ' . count($codes));

        // Find SOUBRE delegation - trying different possible names
        $delegation = Delegation::where('delegation_name', 'LIKE', '%SOUBRE%')
            ->orWhere('name', 'LIKE', '%SOUBRE%')
            ->first();

        if (!$delegation) {
            $this->error('SOUBRE delegation not found in the database!');
            $this->warn('Available delegations:');
            Delegation::select('delegation_name', 'name')->get()->each(function ($del) {
                $this->line($del->delegation_name ?? $del->name);
            });
            return 1;
        }

        $delegationName = $delegation->delegation_name ?? $delegation->name;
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
