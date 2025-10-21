<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Purchase;
use App\Models\Depotvente;
use App\Models\PaiementFailed;
use App\Models\User;
use App\Models\Agribusiness;

class TransformPurchasesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->command->info("Transformation de certains achats en depotventes et en paiements échoués...");

        try {
            // Récupérer tous les achats
            $purchases = Purchase::all();
            
            if ($purchases->count() === 0) {
                $this->command->info("Aucun achat trouvé.");
                return;
            }
            
            // Choisir aléatoirement certains achats pour chaque type de transformation
            $totalPurchases = $purchases->count();
            $depotVenteCount = intval($totalPurchases * 0.2); // 20% en depotventes
            $paiementFailedCount = intval($totalPurchases * 0.15); // 15% en paiements échoués
            
            // Sélectionner aléatoirement les achats pour depotventes
            $depotVentePurchases = $purchases->random($depotVenteCount);
            $remainingPurchases = $purchases->diff($depotVentePurchases);
            
            // Sélectionner aléatoirement les achats pour paiements échoués parmi les restants
            $paiementFailedPurchases = $remainingPurchases->random(min($paiementFailedCount, $remainingPurchases->count()));
            
            // Créer les depotventes
            $depotVenteCreated = 0;
            foreach ($depotVentePurchases as $purchase) {
                // Trouver ou créer une coopérative pour la vente en dépôt
                $user = $purchase->user;
                $agribusiness = $user->agribusiness;
                
                if (!$agribusiness) {
                    // Si l'utilisateur n'a pas de coopérative, en créer une
                    $agribusiness = Agribusiness::first();
                    if (!$agribusiness) {
                        $this->command->error("Aucune coopérative trouvée pour l'achat " . $purchase->id);
                        continue;
                    }
                }
                
                // Créer une vente en dépôt pour cet achat
                Depotvente::create([
                    'id' => \Illuminate\Support\Str::uuid(),
                    'agribusiness_id' => $agribusiness->id,
                    'farmer_id' => $purchase->farmer_id,
                    'purchase_id' => $purchase->id,
                    'due_date' => now()->addDays(rand(30, 90)), // Date d'échéance entre 1 et 3 mois
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                $depotVenteCreated++;
                
                if ($depotVenteCreated % 10 === 0) {
                    $this->command->info($depotVenteCreated . " depotventes créées...");
                }
            }
            
            // Créer les paiements échoués
            $paiementFailedCreated = 0;
            foreach ($paiementFailedPurchases as $purchase) {
                // Trouver un utilisateur pour le paiement échoué
                $user = $purchase->user;
                
                // Créer un paiement échoué pour cet achat
                PaiementFailed::create([
                    'id' => \Illuminate\Support\Str::uuid(),
                    'pos_id' => $user->agribusiness ? $user->agribusiness->pos_id : '123456',
                    'sender' => substr($user->username_panelys ?? $user->phone ?? '1234567890', 0, 15),
                    'receiver' => $purchase->farmer->phone,
                    'amount' => $purchase->amount_push,
                    'type' => $purchase->origin,
                    'reference' => $purchase->reference,
                    'reason' => \Faker\Factory::create()->sentence(),
                    'user_id' => $user->id,
                    'status' => 'IMPAYE',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                // Mettre à jour l'achat pour indiquer qu'il est en attente de paiement
                $purchase->update([
                    'status' => 'IMPAYE'
                ]);
                
                $paiementFailedCreated++;
                
                if ($paiementFailedCreated % 10 === 0) {
                    $this->command->info($paiementFailedCreated . " paiements échoués créés...");
                }
            }
            
            $this->command->info("{$depotVenteCreated} achats transformés en depotventes.");
            $this->command->info("{$paiementFailedCreated} achats transformés en paiements échoués.");
            $this->command->info("Transformation terminée avec succès !");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors de la transformation des achats : " . $e->getMessage());
            throw $e;
        }
    }
}