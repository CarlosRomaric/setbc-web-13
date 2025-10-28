<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;
use App\Models\PurchaseItem;

class UpdatePurchaseAmountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->command->info("Mise à jour des montants d'achat en fonction des poids des items...");

        try {
            // Récupérer tous les achats
            $purchases = Purchase::with('purchaseItems')->get();
            
            $updatedCount = 0;
            
            foreach ($purchases as $purchase) {
                // Calculer le poids total à partir des items d'achat
                $totalWeight = $purchase->purchaseItems->sum('weight');
                
                // Calculer le montant basé sur le poids total et le prix de l'année
                $amount_push = $totalWeight * $purchase->year->price;
                
                // Mettre à jour l'achat avec le nouveau montant
                $purchase->update([
                    'amount_push' => $amount_push,
                    'cash_amount' => $amount_push * 0.1, // Exemple : 10% en espèces
                ]);
                
                $updatedCount++;
                
                if ($updatedCount % 50 === 0) {
                    $this->command->info($updatedCount . " achats mis à jour...");
                }
            }
            
            $this->command->info("{$updatedCount} achats mis à jour avec succès !");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de la mise à jour des montants d'achat : " . $e->getMessage());
            throw $e;
        }
    }
}