<?php

use Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Departement;

class DepartementsTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Departement::truncate();

        Departement::create(['name' => 'Abidjan', '1']);
        Departement::create(['name' => 'Agboville', '2']);
        Departement::create(['name' => 'Sikensi', '2']);
        Departement::create(['name' => 'Tiassalé', '2']);
        Departement::create(['name' => 'Taabo', '2']);
        Departement::create(['name' => 'Koro', '3']);
        Departement::create(['name' => 'Ouaninou', '3']);
        Departement::create(['name' => 'Touba', '3']);
        Departement::create(['name' => 'Boundiali', '4']);
        Departement::create(['name' => 'Kouto', '4']);
        Departement::create(['name' => 'Tengréla', '4']);
        Departement::create(['name' => 'Didievi', '5']);
        Departement::create(['name' => 'Tiébissou', '5']);
        Departement::create(['name' => 'Toumodi', '5']);
        Departement::create(['name' => 'Djekanou', '5']);
        Departement::create(['name' => 'Kounahiri', '6']);
        Departement::create(['name' => 'Mankono', '6']);
        Departement::create(['name' => 'Dianra', '6']);
        Departement::create(['name' => 'Bouna', '7']);
        Departement::create(['name' => 'Doropo', '7']);
        Departement::create(['name' => 'Nassian', '7']);
        Departement::create(['name' => 'Tehini', '7']);
        Departement::create(['name' => 'Bloléquin', '8']);
        Departement::create(['name' => 'Guiglo', '8']);
        Departement::create(['name' => 'Toulepleu', '8']);
        Departement::create(['name' => 'Taï', '8']);
        Departement::create(['name' => 'Kaniasso', '9']);
        Departement::create(['name' => 'Minignan', '9']);
        Departement::create(['name' => 'Béoumi', '10']);
        Departement::create(['name' => 'Botro', '10']);
        Departement::create(['name' => 'Bouaké', '10']);
        Departement::create(['name' => 'Sakassou', '10']);
        Departement::create(['name' => 'Fresco', '11']);
        Departement::create(['name' => 'Sassandra', '11']);
        Departement::create(['name' => 'Gagnoa', '12']);
        Departement::create(['name' => 'Oumé', '12']);
        Departement::create(['name' => 'Bangolo', '13']);
        Departement::create(['name' => 'Duékoué', '13']);
        Departement::create(['name' => 'Kouibly', '13']);
        Departement::create(['name' => 'Facobli', '13']);
        Departement::create(['name' => 'Abengourou', '14']);
        Departement::create(['name' => 'Agnibilékrou', '14']);
        Departement::create(['name' => 'Béttié', '14']);
        Departement::create(['name' => 'Madinani', '15']);
        Departement::create(['name' => 'Odienné', '15']);
        Departement::create(['name' => 'Gbeleban', '15']);
        Departement::create(['name' => 'Seguelon', '15']);
        Departement::create(['name' => 'Buyo', '16']);
        Departement::create(['name' => 'Guéyo', '16']);
        Departement::create(['name' => 'Meagui', '16']);
        Departement::create(['name' => 'Soubré', '16']);
        Departement::create(['name' => 'Divo', '17']);
        Departement::create(['name' => 'Guitry', '17']);
        Departement::create(['name' => 'Lakota', '17']);
        Departement::create(['name' => 'Daoukro', '18']);
        Departement::create(['name' => 'M’Bahiakro', '18']);
        Departement::create(['name' => 'M’Bahiakro', '18']);
        Departement::create(['name' => 'Ouellé', '18']);
        Departement::create(['name' => 'Prikro', '18']);
        Departement::create(['name' => 'Arrah', '19']);
        Departement::create(['name' => 'Bongouanou', '19']);
        Departement::create(['name' => 'M’Batto', '19']);
        Departement::create(['name' => 'Bocanda', '20']);
        Departement::create(['name' => 'Dimbokro', '20']);
        Departement::create(['name' => 'Kouassi-Kouassikro', '20']);
        Departement::create(['name' => 'Dabou', '21']);
        Departement::create(['name' => 'Grand-Lahou', '21']);
        Departement::create(['name' => 'Jacqueville', '21']);
        Departement::create(['name' => 'Adzopé', '22']);
        Departement::create(['name' => 'Akoupé', '22']);
        Departement::create(['name' => 'Alépé', '22']);
        Departement::create(['name' => 'Yakassé-Attobrou', '22']);
        Departement::create(['name' => 'Biankouma', '23']);
        Departement::create(['name' => 'Danané', '23']);
        Departement::create(['name' => 'Man', '23']);
        Departement::create(['name' => 'Zouan-Hounien', '23']);
        Departement::create(['name' => 'Sipilou', '23']);
        Departement::create(['name' => 'Daloa', '24']);
        Departement::create(['name' => 'Issia', '24']);
        Departement::create(['name' => 'Vavoua', '24']);
        Departement::create(['name' => 'Zoukougbeu', '24']);
        Departement::create(['name' => 'Bouaflé', '25']);
        Departement::create(['name' => 'Sinfra', '25']);
        Departement::create(['name' => 'Zuénoula', '25']);
        Departement::create(['name' => 'Bonon', '25']);
        Departement::create(['name' => 'Dikodougou', '26']);
        Departement::create(['name' => 'Korhogo', '26']);
        Departement::create(['name' => 'Sinématiali', '26']);
        Departement::create(['name' => 'M\’Bengué', '26']);
        Departement::create(['name' => 'Ferkessédougou', '27']);
        Departement::create(['name' => 'Ouangolodougou', '27']);
        Departement::create(['name' => 'Kong', '27']);
        Departement::create(['name' => 'Dabakala', '28']);
        Departement::create(['name' => 'Katiola', '28']);
        Departement::create(['name' => 'Niakaramadougou', '28']);
        Departement::create(['name' => 'Bondoukou', '29']);
        Departement::create(['name' => 'Koun-Fao', '29']);
        Departement::create(['name' => 'Sandegue', '29']);
        Departement::create(['name' => 'Tanda', '29']);
        Departement::create(['name' => 'Transua', '29']);
        Departement::create(['name' => 'San-Pédro', '30']);
        Departement::create(['name' => 'Tabou', '30']);
        Departement::create(['name' => 'Aboisso', '31']);
        Departement::create(['name' => 'Adiaké', '31']);
        Departement::create(['name' => 'Grand-Bassam', '31']);
        Departement::create(['name' => 'Tiapoum', '31']);
        Departement::create(['name' => 'Kani', '32']);
        Departement::create(['name' => 'Séguéla', '32']);
        Departement::create(['name' => 'Attiégoukaro', '33']);
        Departement::create(['name' => 'Yamoussoukro', '33']);
    }
}
