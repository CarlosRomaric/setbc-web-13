<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Speculation;
use App\Models\Year;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Farmer;
use App\Models\Storage;
use App\Models\SealedBadge;
use App\Models\Lot;
use App\Models\Sealed;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\PaiementFailed;
use App\Models\AgribusinessSign;
use App\Models\AgribusinessSealed;
use App\Models\Buyer;
use App\Models\Rechargement;
use App\Models\Reclamations;
use App\Models\DeviceInfo;
use App\Models\FarmerSync;
use App\Models\PurchaseSms;
use App\Models\PurchaseContentieux;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;

class PopulateDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:populate {--count=10 : Number of records to create for each model}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Peuple la base de données avec des données factices dans le bon ordre';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $count = $this->option('count');
        
        $this->info("Démarrage du peuplement de la base de données avec {$count} enregistrements par modèle...");

        try {
            // 1. Création des dépendances de base
            $this->info("Création des dépendances de base...");
            $delegations = Delegation::factory()->count($count)->create();
            $this->info("✓ {$count} délégations créées");
            
            $departements = Departement::factory()->count($count)->create();
            $this->info("✓ {$count} départements créés");
            
            $speculations = Speculation::factory()->count($count)->create();
            $this->info("✓ {$count} spéculations créées");
            
            // Créer des années avec des spéculations existantes
            $years = Year::factory()->count($count)->create();
            $this->info("✓ {$count} années créées");

            // 2. Création des coopératives et utilisateurs
            $this->info("Création des coopératives et utilisateurs...");
            $agribusinesses = Agribusiness::factory()->count($count)->create();
            $this->info("✓ {$count} coopératives créées");
            
            $users = User::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " utilisateurs créés");

            // 3. Création des producteurs
            $this->info("Création des producteurs...");
            $farmers = Farmer::factory()->count($count * 5)->create();
            $this->info("✓ " . ($count * 5) . " producteurs créés");

            // 4. Création des autres dépendances
            $this->info("Création des autres dépendances...");
            $storages = Storage::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " stocks créés");
            
            $sealedBadges = SealedBadge::factory()->count($count)->create();
            $this->info("✓ {$count} badges de scellés créés");
            
            $lots = Lot::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " lots créés");

            // 5. Création des scellés
            $this->info("Création des scellés...");
            $seals = Sealed::factory()->count($count * 10)->create();
            $this->info("✓ " . ($count * 10) . " scellés créés");

            // 6. Création des achats et items d'achat
            $this->info("Création des achats et items d'achat...");
            $purchases = Purchase::factory()->count($count * 3)->create();
            $this->info("✓ " . ($count * 3) . " achats créés");
            
            $purchaseItems = PurchaseItem::factory()->count($count * 6)->create();
            $this->info("✓ " . ($count * 6) . " items d'achat créés");

            // 7. Création des chargements et items de chargement
            $this->info("Création des chargements...");
            $chargements = Chargement::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " chargements créés");
            
            $chargementItems = ChargementItem::factory()->count($count * 4)->create();
            $this->info("✓ " . ($count * 4) . " items de chargement créés");

            // 8. Création des autres entités
            $this->info("Création des autres entités...");
            $failedPayments = PaiementFailed::factory()->count($count)->create();
            $this->info("✓ {$count} paiements échoués créés");
            
            $agribusinessSigns = AgribusinessSign::factory()->count($count)->create();
            $this->info("✓ {$count} enregistrements de coopératives créés");
            
            $agribusinessSeals = AgribusinessSealed::factory()->count($count * 5)->create();
            $this->info("✓ " . ($count * 5) . " relations coopérative-scellé créées");
            
            $buyers = Buyer::factory()->count($count)->create();
            $this->info("✓ {$count} acheteurs créés");
            
            $rechargements = Rechargement::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " rechargements créés");
            
            $reclamations = Reclamations::factory()->count($count)->create();
            $this->info("✓ {$count} réclamations créées");
            
            $deviceInfos = DeviceInfo::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " informations d'appareil créées");
            
            $farmerSyncs = FarmerSync::factory()->count($count * 3)->create();
            $this->info("✓ " . ($count * 3) . " synchronisations de producteurs créées");

            // 9. Création des entités restantes
            $this->info("Création des entités restantes...");
            $purchaseSms = PurchaseSms::factory()->count($count)->create();
            $this->info("✓ {$count} SMS d'achat créés");
            
            $purchaseContentieux = PurchaseContentieux::factory()->count($count)->create();
            $this->info("✓ {$count} contentieux d'achat créés");
            
            $verifiedPurchases = VerifiedPurchase::factory()->count($count)->create();
            $this->info("✓ {$count} achats vérifiés créés");
            
            $verifiedPurchaseItems = VerifiedPurchaseItem::factory()->count($count * 2)->create();
            $this->info("✓ " . ($count * 2) . " items d'achat vérifiés créés");

            $this->info("Peuplement de la base de données terminé avec succès !");
            $this->info("Total approximatif d'enregistrements créés : " . ($count * 30 + $count * 10 + $count * 5 + $count * 6 + $count * 4 + $count * 2 + $count * 3 + $count * 2));
            
        } catch (\Exception $e) {
            $this->error("Erreur lors du peuplement de la base de données : " . $e->getMessage());
            return 1;
        }

        return 0;
    }
}
