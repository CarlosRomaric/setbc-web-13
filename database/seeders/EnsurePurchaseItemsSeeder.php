<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Year;

class EnsurePurchaseItemsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->command->info("Vérification et ajout d'items d'achat pour les achats sans items...");

        try {
            // Trouver les achats qui n'ont pas d'items
            $purchasesWithoutItems = Purchase::doesntHave('purchaseItems')->get();
            
            $createdCount = 0;
            
            foreach ($purchasesWithoutItems as $purchase) {
                // Créer un item d'achat avec un poids aléatoire
                $year = $purchase->year; // Récupérer l'année associée à l'achat
                if (!$year) {
                    // Si l'achat n'a pas d'année, utiliser une année existante
                    $year = Year::first();
                    if (!$year) {
                        $this->command->error("Aucune année trouvée pour l'achat " . $purchase->id);
                        continue;
                    }
                }
                
                $weight = \Faker\Factory::create()->randomFloat(2, 50, 100); // Poids entre 50 et 100 kg
                $amount = $weight * $year->price; // Calculer le montant basé sur le prix de l'année
                
                PurchaseItem::create([
                    'id' => \Illuminate\Support\Str::uuid(),
                    'purchase_id' => $purchase->id,
                    'code' => $this->generateSealedCode(),
                    'weight' => $weight,
                    'amount' => $amount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                $createdCount++;
                
                if ($createdCount % 10 === 0) {
                    $this->command->info($createdCount . " items d'achat créés pour des achats sans items...");
                }
            }
            
            $this->command->info("{$createdCount} items d'achat créés pour des achats sans items.");
            
            // Maintenant, mettons à jour tous les montants d'achat
            $this->command->info("Mise à jour des montants d'achat en fonction des poids des items...");
            
            $purchases = Purchase::with('purchaseItems')->get();
            $updatedCount = 0;
            
            foreach ($purchases as $purchase) {
                // Calculer le poids total à partir des items d'achat
                $totalWeight = $purchase->purchaseItems->sum('weight');
                
                // S'assurer que le poids n'est pas 0
                if ($totalWeight <= 0) {
                    // Si le poids est 0 ou négatif, attribuer un poids aléatoire
                    $totalWeight = \Faker\Factory::create()->randomFloat(2, 50, 100);
                    
                    // Mettre à jour les items d'achat avec ce poids s'il n'y en a qu'un
                    if ($purchase->purchaseItems->count() == 1) {
                        $purchaseItem = $purchase->purchaseItems->first();
                        $itemAmount = $totalWeight * $purchase->year->price;
                        
                        $purchaseItem->update([
                            'weight' => $totalWeight,
                            'amount' => $itemAmount
                        ]);
                    } else {
                        // Si plusieurs items, répartir le poids entre eux
                        $weightPerItem = $totalWeight / max(1, $purchase->purchaseItems->count());
                        foreach ($purchase->purchaseItems as $purchaseItem) {
                            $itemAmount = $weightPerItem * $purchase->year->price;
                            $purchaseItem->update([
                                'weight' => $weightPerItem,
                                'amount' => $itemAmount
                            ]);
                        }
                    }
                }
                
                // Calculer le montant basé sur le poids total et le prix de l'année
                $amount_push = $totalWeight * $purchase->year->price;
                
                // Mettre à jour l'achat avec le nouveau montant
                $purchase->update([
                    'amount_push' => $amount_push,
                    'cash_amount' => $amount_push * 0.1, // Exemple : 10% en espèces
                ]);
                
                $updatedCount++;
                
                if ($updatedCount % 50 === 0) {
                    $this->command->info($updatedCount . " achats mis à jour avec des montants non nuls...");
                }
            }
            
            $this->command->info("{$updatedCount} achats mis à jour avec succès !");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de la mise à jour des achats : " . $e->getMessage());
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