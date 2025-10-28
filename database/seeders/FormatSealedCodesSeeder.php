<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\PurchaseItem;

class FormatSealedCodesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->command->info("Formatage des codes de scellés pour qu'ils soient numériques à 12 chiffres...");

        try {
            // Trouver tous les items d'achat avec des codes qui commencent par 'SCELL'
            $itemsToUpdate = PurchaseItem::where('code', 'LIKE', 'SCELL%')->get();
            
            $updatedCount = 0;
            
            foreach ($itemsToUpdate as $item) {
                // Générer un nouveau code numérique à 12 chiffres
                $newCode = $this->generateNumericCode();
                
                // Mettre à jour le code
                $item->update([
                    'code' => $newCode,
                ]);
                
                $updatedCount++;
                
                if ($updatedCount % 50 === 0) {
                    $this->command->info($updatedCount . " codes de scellés mis à jour...");
                }
            }
            
            $this->command->info("{$updatedCount} codes de scellés formatés avec succès au format numérique à 12 chiffres !");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors du formatage des codes de scellés : " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate a random 12-digit numeric code
     *
     * @return string
     */
    private function generateNumericCode()
    {
        // Générer un nombre de 12 chiffres
        $code = '';
        $code .= \Faker\Factory::create()->randomDigitNotNull(); // Premier chiffre non nul
        for ($i = 1; $i < 12; $i++) {
            $code .= \Faker\Factory::create()->randomDigit();
        }
        
        return $code;
    }
}