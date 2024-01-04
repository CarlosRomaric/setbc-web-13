<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Delegation;
use App\Models\Sealed;
use App\Actions\CreateZipFileFromQuery;


class createSealedsZipsSeriesByDepartement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:series {--dr= : Specify the department.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create sealeds series zip files by department.';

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
        $dr = Delegation::where('delegation_name',$this->option('dr'))->get()->first();
        if(!is_null($dr))
        {
            $dr=$dr->delegation_name;
            $lots = [
                'ABENGOUROU'=>[],
                'ABIDJAN'=>[
                    'e7bfd3ef-1a49-4f5d-93a5-a09460e99a4e',
                    'f0dbb9dc-e9bf-41ad-8926-6a45829f69e0'
                ],
                'ABOISSO'=>[],
                'AGBOVILLE'=>[],
                'BONGOUANOU'=>[],
                'DALOA'=>[],
                'DIVO'=>[],
                'DUEKOUE'=>[],
                'GAGNOA'=>[],
                'MAN'=>[],
                'SAN-PEDRO'=>[],
                'SOUBRE'=>[],
                'YAMOUSSOUKRO'=>[]
            ];

            $sealeds = Sealed::whereIn("lot_id",$lots[$dr])->orderBy('code','asc')->get()->toArray();
            $groups = array_chunk($sealeds, 64);
            $encodedGroups = [];
            foreach ($groups as $group) {
                $binaryString = '';
                foreach ($group as $sealed) {
                    $binaryString .= ($sealed['statut'] === 'USED') ? '1' : '0';
                }
                $binaryString = strrev($binaryString);
                $value = bindec($binaryString);
                $value = dechex((int)$value);
                $encodedGroups[]=$value;
    
            }

            (new CreateZipFileFromQuery())->run($encodedGroups, $dr, "zip-files/sealeds/series");
            var_dump($dr . " Series Zipped File was created Successfully");

        }else{
            var_dump("DR not found!");
        }

            
        

        return 0;
    }
}
