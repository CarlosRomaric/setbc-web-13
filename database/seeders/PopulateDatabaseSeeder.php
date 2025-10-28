<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Database\Factories\RegionFactory;
use Database\Factories\DelegationFactory;
use Database\Factories\SpeculationFactory;
use Database\Factories\DepartementFactory;
use Database\Factories\YearFactory;
use Database\Factories\AgribusinessFactory;
use Database\Factories\UserFactory;
use Database\Factories\FarmerFactory;
use Database\Factories\StorageFactory;
use Database\Factories\SealedBadgeFactory;
use Database\Factories\LotFactory;
use Database\Factories\SealedFactory;
use Database\Factories\PurchaseFactory;
use Database\Factories\PurchaseItemFactory;
use Database\Factories\ChargementFactory;
use Database\Factories\ChargementItemFactory;
use Database\Factories\PaiementFailedFactory;
use Database\Factories\AgribusinessSignFactory;
use Database\Factories\AgribusinessSealedFactory;
use Database\Factories\BuyerFactory;
use Database\Factories\RechargementFactory;
use Database\Factories\ReclamationFactory;
use Database\Factories\DeviceInfoFactory;
use Database\Factories\FarmerSyncFactory;
use Database\Factories\PurchaseSmsFactory;
use Database\Factories\PurchaseContentieuxFactory;
use Database\Factories\VerifiedPurchaseFactory;
use Database\Factories\VerifiedPurchaseItemFactory;
use App\Models\Year;
use App\Models\Speculation;

class PopulateDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $count = 2; // Nombre d'enregistrements par modèle
        
        $this->command->info("Démarrage du peuplement de la base de données avec {$count} enregistrements par modèle...");

        try {
            // 1. Création des tables sans relations
            $this->command->info("Création des tables sans relations...");
            $regions = RegionFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} régions créées");
            
            $delegations = DelegationFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} délégations créées");
            
            $speculations = SpeculationFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} spéculations créées");

            // 2. Création des tables avec relations vers les tables créées ci-dessus
            $this->command->info("Création des tables avec relations...");
            $departements = DepartementFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} départements créés");
            
            // Créer les années mais sans spécifier la speculation_id initialement
            // On mettra à jour les spécifications après coup
            $years = [];
            for ($i = 0; $i < $count; $i++) {
                $speculation = Speculation::inRandomOrder()->first();
                $year = YearFactory::new()->create(['speculation_id' => $speculation->id]);
                $years[] = $year;
            }
            $this->command->info("✓ {$count} années créées");

            // 3. Création des tables dépendantes
            $agribusinesses = AgribusinessFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} coopératives créées");
            
            $users = UserFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " utilisateurs créés");

            $farmers = FarmerFactory::new()->count($count * 5)->create();
            $this->command->info("✓ " . ($count * 5) . " producteurs créés");

            // 4. Autres tables
            $storages = StorageFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " stocks créés");
            
            $sealedBadges = SealedBadgeFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} badges de scellés créés");
            
            $lots = LotFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " lots créés");

            $seals = SealedFactory::new()->count($count * 10)->create();
            $this->command->info("✓ " . ($count * 10) . " scellés créés");

            $purchases = PurchaseFactory::new()->count($count * 3)->create();
            $this->command->info("✓ " . ($count * 3) . " achats créés");
            
            $purchaseItems = PurchaseItemFactory::new()->count($count * 6)->create();
            $this->command->info("✓ " . ($count * 6) . " items d'achat créés");

            $chargements = ChargementFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " chargements créés");
            
            $chargementItems = ChargementItemFactory::new()->count($count * 4)->create();
            $this->command->info("✓ " . ($count * 4) . " items de chargement créés");

            $failedPayments = PaiementFailedFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} paiements échoués créés");
            
            $agribusinessSigns = AgribusinessSignFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} enregistrements de coopératives créés");
            
            $agribusinessSeals = AgribusinessSealedFactory::new()->count($count * 5)->create();
            $this->command->info("✓ " . ($count * 5) . " relations coopérative-scellé créés");
            
            $buyers = BuyerFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} acheteurs créés");
            
            $rechargements = RechargementFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " rechargements créés");
            
            $reclamations = ReclamationFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} réclamations créés");
            
            $deviceInfos = DeviceInfoFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " informations d'appareil créés");
            
            $farmerSyncs = FarmerSyncFactory::new()->count($count * 3)->create();
            $this->command->info("✓ " . ($count * 3) . " synchronisations de producteurs créés");

            $purchaseSms = PurchaseSmsFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} SMS d'achat créés");
            
            $purchaseContentieux = PurchaseContentieuxFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} contentieux d'achat créés");
            
            $verifiedPurchases = VerifiedPurchaseFactory::new()->count($count)->create();
            $this->command->info("✓ {$count} achats vérifiés créés");
            
            $verifiedPurchaseItems = VerifiedPurchaseItemFactory::new()->count($count * 2)->create();
            $this->command->info("✓ " . ($count * 2) . " items d'achat vérifiés créés");

            $this->command->info("Peuplement de la base de données terminé avec succès !");
            $total = ($count * 30 + $count * 10 + $count * 5 + $count * 6 + $count * 4 + $count * 2 + $count * 3 + $count * 2);
            $this->command->info("Total approximatif d'enregistrements créés : {$total}");
            
        } catch (\Exception $e) {
            $this->command->error("Erreur lors du peuplement de la base de données : " . $e->getMessage());
            throw $e;
        }
    }
}