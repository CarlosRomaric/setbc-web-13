<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Delegation;
use Illuminate\Support\Facades\DB;

class DelegationCoordinatesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates latitude and longitude for each delegation in Côte d'Ivoire
     *
     * @return void
     */
    public function run()
    {
        // Verified coordinates from multiple credible sources (GPS-coordinates.net, latitude.to, dateandtime.info)
        $coordinates = [
            'DIVO' => [
                'latitude' => 5.833333,   // 5°50'N
                'longitude' => -5.366667  // 5°22'W
            ],
            'ABENGOUROU' => [
                'latitude' => 6.72972,    // 6°43'47"N
                'longitude' => -3.49639   // 3°29'47"W
            ],
            'SOUBRE' => [
                'latitude' => 5.7856,     // 5°47'8"N
                'longitude' => -6.6083    // 6°36'30"W
            ],
            'ABIDJAN' => [
                'latitude' => 5.345317,   // 5°20'43"N
                'longitude' => -4.024429  // 4°1'28"W
            ],
            'ABOISSO' => [
                'latitude' => 5.4675,     // 5°28'3"N
                'longitude' => -3.21444   // 3°12'52"W
            ],
            'BONGOUANOU' => [
                'latitude' => 6.64753,    // 6°38'51"N
                'longitude' => -4.20466   // 4°12'17"W
            ],
            'DUEKOUE' => [
                'latitude' => 6.74738,    // 6°44'51"N
                'longitude' => -7.36246   // 7°21'45"W
            ],
            'MAN' => [
                'latitude' => 7.406427,   // 7°24'23"N
                'longitude' => -7.557223  // 7°33'26"W
            ],
            'YAMOUSSOUKRO' => [
                'latitude' => 6.82055,    // 6°49'14"N
                'longitude' => -5.27674   // 5°16'36"W
            ],
            'GAGNOA' => [
                'latitude' => 6.133333,   // 6°8'N
                'longitude' => -5.933333  // 5°56'W
            ],
            'DALOA' => [
                'latitude' => 6.888334,   // 6°53'18"N
                'longitude' => -6.439689  // 6°26'23"W
            ],
            'AGBOVILLE' => [
                'latitude' => 5.92801,    // 5°55'41"N
                'longitude' => -4.21319   // 4°12'47"W
            ],
            'SAN-PEDRO' => [
                'latitude' => 4.757869,   // 4°45'28"N
                'longitude' => -6.642433  // 6°38'33"W
            ]
        ];

        foreach ($coordinates as $delegationName => $coords) {
            DB::table('delegations')
                ->where('delegation_name', $delegationName)
                ->update([
                    'latitude' => $coords['latitude'],
                    'longitude' => $coords['longitude'],
                    'updated_at' => now()
                ]);
        }

        $this->command->info('Delegation coordinates updated successfully!');
        $this->command->info('Total delegations updated: ' . count($coordinates));
    }
}
