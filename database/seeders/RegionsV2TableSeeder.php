<?php

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Region;

class RegionsV2TableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Region::truncate();
        Region::create(['name' => 'District autonome d\'Abidjan']);
        Region::create(['name' => 'Région de l\'Agnéby-Tiassa']);
        Region::create(['name' => 'Région du Bafing']);
        Region::create(['name' => 'Région du Bagoué']);
        Region::create(['name' => 'Région du Bélier']);
        Region::create(['name' => 'Région du Béré']);
        Region::create(['name' => 'Région de Bounkani']);
        Region::create(['name' => 'Région du Cavally']);
        Region::create(['name' => 'Région du Folon']);
        Region::create(['name' => 'Région du Gbêkê']);
        Region::create(['name' => 'Région du Gbôklé']);
        Region::create(['name' => 'Région du Gôh']);
        Region::create(['name' => 'Région du Guémon']);
        Region::create(['name' => 'Région de l\'Indénié-Djuablin']);
        Region::create(['name' => 'Région du Kabadougou']);
        Region::create(['name' => 'Région de la Nawa']);
        Region::create(['name' => 'Région du Lôh-Djiboua']);
        Region::create(['name' => 'Région de l\'Iffou']);
        Region::create(['name' => 'Région du Moronou']);
        Region::create(['name' => 'Région du N\'Zi']);
        Region::create(['name' => 'Région du Grands Ponts']);
        Region::create(['name' => 'Région de La Mé']);
        Region::create(['name' => 'Région du Tonkpi']);
        Region::create(['name' => 'Région du Haut-Sassandra']);
        Region::create(['name' => 'Région de la Marahoué']);
        Region::create(['name' => 'Région du Poro']);
        Region::create(['name' => 'Région du Tchologo']);
        Region::create(['name' => 'Région du Hambol']);
        Region::create(['name' => 'Région du Gontougou']);
        Region::create(['name' => 'Région de San-Pédro']);
        Region::create(['name' => 'Région du Sud-Comoé']);
        Region::create(['name' => 'Région du Worodougou']);
        Region::create(['name' => 'District autonome de Yamoussoukro']);
    }
}
