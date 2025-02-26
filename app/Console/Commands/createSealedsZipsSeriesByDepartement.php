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
        $dr = Delegation::where('delegation_name', $this->option('dr'))->get()->first();
        if (!is_null($dr)) {
            $dr = $dr->delegation_name;



            $lots = [
                'ABENGOUROU' => [
                    '9b7cef37-17d1-43d4-9ff7-3d3542ce5b04',

                ],
                'ABIDJAN' => [
                    'e7bfd3ef-1a49-4f5d-93a5-a09460e99a4e',
                    'f0dbb9dc-e9bf-41ad-8926-6a45829f69e0',
                    '8396e13e-7021-4c1b-ad51-f5897265d5bd'
                ],
                'ABOISSO' => [
                    '12e456a1-fe33-4d8d-b397-b97973f18c91'
                ],
                'AGBOVILLE' => [
                    '83042684-22e6-4456-a7a8-c21c44a75c94'
                ],
                'BONGOUANOU' => [
                    'c1331cf7-79c8-4945-b503-b89eb3c64784'
                ],
                'DALOA' => [
                    'b3d45edf-75a4-428f-97e4-1dc3c6657e97',
                    '9e299885-3f1f-4109-8211-d4ae50b0b041',
                    '9d5ae188-1c47-4ddc-b277-66b2a5c34653'
                ],
                'DIVO' => [
                    '64a55a31-a501-4562-bea9-f72bb2b6ebee',
                    'b1ff4416-3eb7-42de-bbf4-e6be551af187'
                ],
                'DUEKOUE' => [
                    '69df4244-154b-46ad-a6f7-9d86174dab88',
                    '9063c4ac-3bed-4d60-9c8c-9a28d23cc33a'
                ],
                'GAGNOA' => [
                    'ad14345d-abdf-4c84-88a2-3223a2c3c36a',
                    '2c574b2d-29e2-4f9a-bf1e-d9718841fb36',
                    'f33f57d0-a7a7-4dcf-9b66-62e6ae7e436c'
                ],
                'MAN' => [
                    'db04297b-f633-4501-9f2d-c1f2f8b123d7',
                    '00a90350-373f-4367-ad14-4b9971920ec6',
                    'c3334f0b-7851-4d9f-9e17-f23f5ea99eca'
                ],
                'SAN-PEDRO' => [
                    '09671ad8-1a60-4fa8-9ed6-b6e7369e5f4d'
                ],
                'SOUBRE' => [
                    '9b4a91e8-b90b-479b-b477-c231c5c1fe78'
                ],
                'YAMOUSSOUKRO' => [
                    '1a3a8ac9-172b-42e9-8266-67d89dc2eb07'
                ]
            ];



            $sealeds = Sealed::whereIn("lot_id", $lots[$dr])->orderBy('code', 'asc')->limit(840000)->get()->toArray();
            $groups = array_chunk($sealeds, 64);
            $encodedGroups = [];
            foreach ($groups as $group) {
                $binaryString = '';
                foreach ($group as $sealed) {
                    $binaryString .= ($sealed['statut'] === 'USED') ? '1' : '0';
                }
                $binaryString = strrev($binaryString);
                $value = bindec($binaryString);
                $value = sprintf('%d', $value);
                //$value = dechex((int)$value);
                // If the most significant bit is set, add a high-order bit to make it positive
                if ($value < 0) {
                    $value = $value & PHP_INT_MAX;
                }
                $value = sprintf('%d', $value);
                $encodedGroups[] = $value;

            }

            (new CreateZipFileFromQuery())->run($encodedGroups, $dr, "zip-files/sealeds/series");
            var_dump($dr . " Series Zipped File was created Successfully");

        } else {
            var_dump("DR not found!");
        }




        return 0;
    }
}