<?php

namespace Database\Factories;

use App\Models\Farmer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class FarmerFactory extends Factory
{
    protected $model = Farmer::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $civility = $this->faker->randomElement(['M', 'Mme', 'Mlle']);
        
        return [
            'id' => (string) Str::uuid(),
            'identifier' => 'FARM' . strtoupper(Str::random(8)),
            'lastname' => $this->getIvorianLastName(),
            'firstname' => $this->getIvorianFirstName(),
            'civility' => $civility,
            'phone' => $this->faker->unique()->phoneNumber(),
            'birthday' => $this->faker->date('Y-m-d', '2000-01-01'),
            'other_phone' => $this->faker->optional()->phoneNumber(),
            'older_phone' => $this->faker->optional()->phoneNumber(),
            'sub_prefecture' => $this->getIvorianSubPrefecture(),
            'birth_place' => $this->getIvorianCity(),
            'residence' => $this->getIvorianAddress(),
            'delegation' => $this->getIvorianDelegation(),
            'departement' => $this->getIvorianDepartement(),
            'picture' => null,
            'agribusiness_id' => null, // Will be set by relationship
            'buyer_id' => null, // Will be set by relationship
            'numPieceIdentite' => $this->faker->optional()->bothify('??########'),
            'kyc' => $this->faker->optional()->randomElement(["-2", "-1", "0", "1", "2"]),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Get a random Ivorian last name
     *
     * @return string
     */
    private function getIvorianLastName()
    {
        // Include the IvorianNames file or access the data directly
        $lastNames = [
            // Akan/Baoulé
            'Kouassi', 'Kouadio', 'Koffi', 'Kouakou', 'Kouame', 'N\'Guessan', 'N\'Dri', 'N\'Goan', 'N\'Diaye', 'N\'Dagni',
            'N\'Goran', 'N\'Dagni', 'N\'Gatta', 'N\'Dri', 'N\'Guessan', 'N\'Gatta', 'N\'Dagni', 'N\'Goran', 'N\'Diaye', 'N\'Dagni',
            
            // Mandé
            'Koné', 'Cissé', 'Kouyaté', 'Diarra', 'Sissoko', 'Traoré', 'Diallo', 'Keïta', 'Coulibaly', 'Sylla',
            'Dramé', 'Sow', 'Diabaté', 'Dembele', 'Toure', 'Fofana', 'Samaké', 'Sanogo', 'Kante', 'Sarr',
            
            // Krou
            'Gbéhouno', 'Gnagna', 'Gbéhouo', 'Gnégné', 'Blé', 'Yao', 'Zadi', 'Djé', 'N\'Zi', 'Kouamé',
            'Kouadio', 'Koffi', 'Kouassi', 'Kouakou', 'Kouame', 'Koffi', 'Kouadio', 'Kouassi', 'Kouakou', 'Kouame',
            
            // Divers
            'Adja', 'Adou', 'Affi', 'Ahui', 'Akacou', 'Akissi', 'Alain', 'Anoh', 'Assale', 'Atsé',
            'Bamba', 'Konan', 'Kouadio', 'N\'Gbo', 'Yao', 'Koffi', 'Kouakou', 'Kouassi', 'Djedje', 'Affoue',
        ];
        
        return $this->faker->randomElement($lastNames);
    }

    /**
     * Get a random Ivorian first name
     *
     * @return string
     */
    private function getIvorianFirstName()
    {
        $firstNames = [
            // Akan
            'Koffi', 'Koffi', 'Kouassi', 'Kouadio', 'Koffi', 'Kouame', 'Kouakou', 'Kouassi', 'Kouadio',
            'Akissi', 'Akissi', 'Akissi', 'Akissi', 'Affoué', 'Affoué', 'Affoué', 'Akissi', 'Affoué',
            
            // Baoulé
            'Kouassi', 'Kouadio', 'Koffi', 'Kouakou', 'Kouame', 'Koffi', 'Kouadio', 'Kouassi', 'Kouakou', 'Kouame',
            'Akissi', 'Affoué', 'Awa', 'Abla', 'Akos', 'Akissi', 'Affoué', 'Awa', 'Abla', 'Akos',
            
            // Mandé
            'Koné', 'Cissé', 'Kouyaté', 'Diarra', 'Sissoko', 'Traoré', 'Diallo', 'Keïta', 'Demba', 'Soumaïla',
            'Fanta', 'Maimouna', 'Aminata', 'Mariam', 'Oumou', 'Fatoumata', 'Awa', 'Binta', 'Ramatou', 'Kadiatou',
            
            // Krou
            'Gbéhouno', 'Gnagna', 'Gbéhouo', 'Gnégné', 'Kouassi', 'Kouadio', 'Kouame', 'Kouakou', 'Koffi', 'Kouassi',
            'Kouassi', 'Kouame', 'Gbéhouno', 'Gnégné', 'Gbéhouo', 'Gnagna', 'Koffi', 'Kouadio', 'Kouakou', 'Kouassi',
            
            // Divers
            'Adama', 'Issa', 'Moussa', 'Bakary', 'Amara', 'Oumar', 'Sékou', 'Balla', 'Alpha', 'Mory',
            'Awa', 'Aminata', 'Mariam', 'Oumou', 'Fatou', 'Maimouna', 'Ramatou', 'Kadiatou', 'Binta', 'Sira',
        ];
        
        return $this->faker->randomElement($firstNames);
    }

    /**
     * Get a random Ivorian sub-prefecture
     *
     * @return string
     */
    private function getIvorianSubPrefecture()
    {
        $subPrefectures = [
            'Abobo', 'Anyama', 'Koumassi', 'Marcory', 'Plateau', 'Treichville', 'Cocody', 'Yopougon',
            'Adjamé', 'Attécoubé', 'Songon', 'Port-Bouët', 'Bingerville', 'Abengourou', 'Adzopé', 'Agnibilékrou',
            'Bocanda', 'Bouaké', 'Boundiali', 'Daloa', 'Divo', 'Ferkessédougou', 'Gagnoa', 'Grand-Bassam',
            'Guiglo', 'Katiola', 'Korhogo', 'Lakota', 'Man', 'Mankono', 'Odienné', 'Sakassou', 'Sassandra',
            'Séguéla', 'Sinfra', 'Soubré', 'Touba', 'Toumodi', 'Vavoua', 'Yamoussoukro'
        ];
        
        return $this->faker->randomElement($subPrefectures);
    }

    /**
     * Get a random Ivorian city
     *
     * @return string
     */
    private function getIvorianCity()
    {
        $cities = [
            'Abidjan', 'Bouaké', 'Yamoussoukro', 'Daloa', 'Korhogo', 'Man', 'San-Pédro', 'Abengourou',
            'Séguéla', 'Odienné', 'Gagnoa', 'Divo', 'Soubré', 'Boundiali', 'Ferkessédougou', 'Agboville',
            'Sinfra', 'Toumodi', 'Dimbokro', 'Bingerville', 'Grand-Bassam', 'Touba', 'Mankono', 'Sakassou',
            'Bangolo', 'Guiglo', 'Lakota', 'Aboisso', 'Adzopé', 'Ayamé', 'Bocanda', 'Daoukro', 'Bouaflé'
        ];
        
        return $this->faker->randomElement($cities);
    }

    /**
     * Get a random Ivorian address format
     *
     * @return string
     */
    private function getIvorianAddress()
    {
        $streets = [
            'Rue des Hôpitaux', 'Rue du Commerce', 'Rue de la Paix', 'Rue Président Houphouët-Boigny',
            'Avenue des Martyrs', 'Avenue du Général de Gaulle', 'Rue de la République', 'Avenue de la Paix',
            'Rue du Marché', 'Rue des Écoles', 'Avenue Félix Houphouët-Boigny', 'Avenue Charles de Gaulle',
            'Rue du Stade', 'Rue des Artisans', 'Avenue de la République', 'Rue de la Liberté'
        ];
        
        return $this->faker->randomElement($streets) . ', ' . $this->faker->city();
    }

    /**
     * Get a random Ivorian delegation
     *
     * @return string
     */
    private function getIvorianDelegation()
    {
        $delegations = [
            'Abidjan', 'Yamoussoukro', 'Bouaké', 'Daloa', 'Korhogo', 'Man', 'San-Pédro', 'Abengourou',
            'Séguéla', 'Odienné', 'Gagnoa', 'Divo', 'Soubré', 'Boundiali', 'Ferkessédougou', 'Agboville'
        ];
        
        return $this->faker->randomElement($delegations);
    }

    /**
     * Get a random Ivorian department
     *
     * @return string
     */
    private function getIvorianDepartement()
    {
        $departements = [
            'Abidjan', 'Yamoussoukro', 'Bouaké', 'Daloa', 'Korhogo', 'Man', 'San-Pédro', 'Abengourou',
            'Séguéla', 'Odienné', 'Gagnoa', 'Divo', 'Soubré', 'Boundiali', 'Ferkessédougou', 'Agboville',
            'Sinfra', 'Toumodi', 'Dimbokro', 'Bingerville', 'Grand-Bassam', 'Touba', 'Mankono', 'Sakassou'
        ];
        
        return $this->faker->randomElement($departements);
    }
}