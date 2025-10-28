<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;
use Carbon\Carbon;

class SetPaymentDatesForPaidPurchasesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->command->info("Mise à jour des dates de paiement pour les achats PAYE...");

        try {
            // Trouver tous les achats PAYE sans date de paiement
            $purchasesToUpdate = Purchase::where('status', 'PAYE')
                                          ->whereNull('date_paiement')
                                          ->get();
            
            $updatedCount = 0;
            
            foreach ($purchasesToUpdate as $purchase) {
                // Définir la date de paiement comme étant une date récente
                // On peut utiliser la date de création de l'achat ou une date aléatoire récente
                $paymentDate = $purchase->created_at ?? now();
                
                // Convertir en Carbon si c'est une chaîne
                if (is_string($paymentDate)) {
                    $paymentDate = Carbon::parse($paymentDate);
                }
                
                // Si la date de création est très ancienne, utiliser une date récente
                if ($paymentDate instanceof Carbon && $paymentDate->diffInDays(now()) > 365) {
                    $paymentDate = now()->subDays(rand(1, 30));
                }
                
                // Mettre à jour l'achat avec la date de paiement
                $purchase->update([
                    'date_paiement' => $paymentDate,
                ]);
                
                $updatedCount++;
                
                if ($updatedCount % 10 === 0) {
                    $this->command->info($updatedCount . " dates de paiement mises à jour...");
                }
            }
            
            $this->command->info("{$updatedCount} dates de paiement mises à jour avec succès !");
            
            // Vérifier s'il reste des achats PAYE sans date de paiement
            $remainingWithoutPaymentDate = Purchase::where('status', 'PAYE')
                                                   ->whereNull('date_paiement')
                                                   ->count();
                                                   
            if ($remainingWithoutPaymentDate > 0) {
                $this->command->info("Il reste {$remainingWithoutPaymentDate} achats PAYE sans date de paiement.");
            } else {
                $this->command->info("Tous les achats PAYE ont désormais une date de paiement.");
            }
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de la mise à jour des dates de paiement : " . $e->getMessage());
            throw $e;
        }
    }
}