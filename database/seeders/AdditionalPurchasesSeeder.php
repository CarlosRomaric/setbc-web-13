<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;
use App\Models\Farmer;
use App\Models\User;
use App\Models\Year;
use Database\Factories\PurchaseFactory;

class AdditionalPurchasesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $count = 50; // Nombre d'achats supplémentaires à créer
        
        $this->command->info("Ajout de {$count} achats supplémentaires...");

        try {
            // Vérifier si les dépendances existent
            $existingFarmers = Farmer::count();
            $existingUsers = User::count();
            $existingYears = Year::count();
            
            if ($existingFarmers === 0) {
                $this->command->error("Aucun producteur trouvé. Veuillez d'abord créer des producteurs.");
                return;
            }
            
            if ($existingUsers === 0) {
                $this->command->error("Aucun utilisateur trouvé. Veuillez d'abord créer des utilisateurs.");
                return;
            }
            
            if ($existingYears === 0) {
                $this->command->error("Aucune année trouvée. Veuillez d'abord créer des années.");
                return;
            }
            
            // Créer des achats supplémentaires
            for ($i = 0; $i < $count; $i++) {
                // Sélectionner aléatoirement parmi les données existantes
                $randomFarmer = Farmer::inRandomOrder()->first();
                $randomUser = User::inRandomOrder()->first();
                $randomYear = Year::inRandomOrder()->first();
                
                Purchase::create([
                    'id' => \Illuminate\Support\Str::uuid(),
                    'reference' => $this->generatePurchaseReference(),
                    'farmer_id' => $randomFarmer->id,
                    'user_id' => $randomUser->id,
                    'amount_push' => \Faker\Factory::create()->randomFloat(2, 5000, 50000),
                    'latitude' => \Faker\Factory::create()->optional()->latitude,
                    'longitude' => \Faker\Factory::create()->optional()->longitude,
                    'origin' => \Faker\Factory::create()->randomElement(['ONLINE', 'OFFLINE']),
                    'type' => \Faker\Factory::create()->optional()->word,
                    'year_id' => $randomYear->id,
                    'reference_synchro' => \Faker\Factory::create()->optional()->uuid,
                    'status' => \Faker\Factory::create()->randomElement(['PAYE', 'IMPAYE']),
                    'certifications' => \Faker\Factory::create()->optional()->text(),
                    'cash_amount' => \Faker\Factory::create()->randomFloat(2, 0, 40000),
                    'setbc_reference' => $this->generatePurchaseReference(),
                    // Exclure les champs qui pourraient ne pas exister dans la structure actuelle
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                if (($i + 1) % 10 === 0) {
                    $this->command->info(($i + 1) . " achats créés...");
                }
            }
            
            $this->command->info($count . " achats supplémentaires ajoutés avec succès !");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de l'ajout des achats : " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate a random purchase reference in the format P-XXX-XXX
     *
     * @return string
     */
    private function generatePurchaseReference()
    {
        $firstPrefix = rand(100, 999);
        $secondPrefix = rand(100, 999);

        return "P-{$firstPrefix}-{$secondPrefix}";
    }
}