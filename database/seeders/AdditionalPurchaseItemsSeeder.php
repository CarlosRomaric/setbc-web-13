<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Database\Factories\PurchaseItemFactory;

class AdditionalPurchaseItemsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $count = 100; // Nombre d'items d'achat à créer
        $purchases = Purchase::all();
        
        if ($purchases->count() === 0) {
            $this->command->error("Aucun achat trouvé. Veuillez d'abord créer des achats.");
            return;
        }
        
        $this->command->info("Ajout de {$count} items d'achat liés aux achats existants...");

        try {
            for ($i = 0; $i < $count; $i++) {
                // Sélectionner un achat aléatoire parmi ceux existants
                $randomPurchase = $purchases->random();
                
                // Récupérer l'année de l'achat pour calculer le montant
                $year = $randomPurchase->year;
                $weight = \Faker\Factory::create()->randomFloat(2, 50, 100); // Poids entre 50 et 100 kg
                $amount = $weight * $year->price; // Calculer le montant basé sur le prix de l'année
                
                PurchaseItem::create([
                    'id' => \Illuminate\Support\Str::uuid(),
                    'purchase_id' => $randomPurchase->id,
                    'code' => $this->generateSealedCode(),
                    'weight' => $weight,
                    'amount' => $amount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                if (($i + 1) % 10 === 0) {
                    $this->command->info(($i + 1) . " items d'achat créés...");
                }
            }
            
            $this->command->info("{$count} items d'achat supplémentaires ajoutés avec succès !");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de l'ajout des items d'achat : " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate a random sealed code in various formats
     *
     * @return string
     */
    private function generateSealedCode()
    {
        // Randomly choose between numeric and alphanumeric formats
        if (\Faker\Factory::create()->boolean) {
            // Numeric format: 12 digits - using randomDigitNotNull for first digit and randomDigit for others
            $code = \Faker\Factory::create()->randomDigitNotNull();
            for ($i = 1; $i < 12; $i++) {
                $code .= \Faker\Factory::create()->randomDigit();
            }
            return $code;
        } else {
            // Alphanumeric format: SCELL + 3 digits
            $number = \Faker\Factory::create()->randomNumber(3);
            return 'SCELL' . str_pad($number, 3, '0', STR_PAD_LEFT);
        }
    }
}