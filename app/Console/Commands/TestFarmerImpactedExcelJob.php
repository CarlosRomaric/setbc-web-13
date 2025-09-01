<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Year;
use App\Models\Farmer;
use App\Models\Purchase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;

class TestFarmerImpactedExcelJob extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:farmer-impacted-job {userId} {email} {yearId} {filename}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Exécute la logique du job FarmerImpactedExcelJob directement dans la console pour le test.";

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $userId = $this->argument('userId');
        $yearId = $this->argument('yearId');

        $this->info("--- Début de l'analyse de la requête ---");

        // 1. Vérification des entrées
        $user = User::find($userId);
        if (!$user) {
            $this->error("Utilisateur avec l'ID {$userId} non trouvé.");
            return 1;
        }
        $this->info("✅ Utilisateur trouvé : {$user->name} (Type: {$user->type})");

        $year = Year::find($yearId);
        if (!$year) {
            $this->error("Année avec l'ID {$yearId} non trouvée.");
            return 1;
        }
        $this->info("✅ Année trouvée : {$year->name}");

        // 2. Définition de la période
        $startDate = $year->year_start_at;
        $endDate = date('Y-m-d');
        $this->info("🗓️ Période de recherche des achats : du {$startDate} au {$endDate}");

        // 3. Sous-requête : Agriculteurs avec des achats dans la période
        $farmerSubquery = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->select('farmer_id')
            ->distinct();
        
        $farmerIds = $farmerSubquery->pluck('farmer_id');

        if ($farmerIds->isEmpty()) {
            $this->error("❌ Problème : Aucun achat (et donc aucun agriculteur) n'a été trouvé dans la période spécifiée.");
            $this->comment("Vérifiez s'il y a des enregistrements dans la table 'purchases' avec un 'created_at' entre {$startDate} et {$endDate}.");
            return 1;
        }
        $this->info("✅ Étape 1 : {$farmerIds->count()} agriculteurs uniques trouvés dans les achats de la période.");

        // 4. Requête de base sur les agriculteurs
        $this->info("💡 Test en ignorant les Global Scopes (ex: SoftDeletes)...");
        $baseQuery = Farmer::withoutGlobalScopes()
            ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
            ->whereIn('farmers.id', $farmerIds);
        
        $countBeforeFilter = $baseQuery->count();
        if ($countBeforeFilter === 0) {
            $this->error("❌ Problème : Les ID agriculteurs trouvés dans les achats ne correspondent à aucun enregistrement dans la table 'farmers'.");
            $this->comment("Vérifiez la cohérence des données entre 'purchases.farmer_id' et 'farmers.id'.");
            return 1;
        }
        $this->info("✅ Étape 2 : {$countBeforeFilter} agriculteurs correspondants trouvés avant le filtrage par utilisateur.");

        // 5. Application des filtres par type d'utilisateur
        if ($user->type == "DELEGATION") {
            $this->line("Filtre appliqué : Type DÉLÉGATION (delegation_id: {$user->delegation_id})");
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $this->line("Filtre appliqué : Type COOPÉRATIVE/ADG (agribusiness_id: {$user->agribusiness_id})");
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        } else {
            $this->line("Aucun filtre spécifique au type d'utilisateur '{$user->type}' n'a été appliqué.");
        }

        $finalCount = $baseQuery->count();
        if ($finalCount === 0) {
            $this->warn("⚠️ Attention : Après application des filtres pour l'utilisateur, aucun agriculteur ne correspond.");
        } else {
            $this->info("✅ Étape 3 : {$finalCount} agriculteurs trouvés après application de tous les filtres.");
        }

        $this->info("\n--- Requête SQL finale ---");
        $this->comment("Cette requête est celle qui est exécutée pour récupérer les données. Vous pouvez la copier pour la tester dans un client SQL.");
        
        // Affiche la requête SQL avec les "bindings" (les valeurs des '?')
        dump($baseQuery->toSql());
        dump($baseQuery->getBindings());

        return 0;
    }
}