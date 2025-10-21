<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;

class UpdatePurchasePaymentDatesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->command->info("Vérification des achats PAYE dans la base de données...");

        try {
            // Trouver tous les achats PAYE
            $purchasesToUpdate = Purchase::where('status', 'PAYE')->get();
            
            $updatedCount = 0;
            
            foreach ($purchasesToUpdate as $purchase) {
                // Afficher simplement les informations des achats PAYE
                $updatedCount++;
                
                if ($updatedCount % 50 === 0) {
                    $this->command->info($updatedCount . " achats PAYE vérifiés...");
                }
            }
            
            $this->command->info("{$updatedCount} achats PAYE trouvés dans la base de données.");
            $this->command->info("Note : La colonne 'date_paiement' n'existe pas dans la structure actuelle de la table purchases.");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de la vérification des achats : " . $e->getMessage());
            throw $e;
        }
    }
}