<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateSetbcDelegueIds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generate:setbc-delegue-ids';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Générez des ID de base36 pour tous les Délegues en fonction de leur position sur 2 caractères';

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
        // Récupère uniquement les users DELEGUE sans idSetbcDelegue
        $deleguesWithoutId = User::where('type', 'DELEGUE')
            ->whereNull('idSetbcDelegue')
            ->orderBy('id')
            ->get();

        if ($deleguesWithoutId->isEmpty()) {
            $this->info("Tous les délégués ont déjà un idSetbcDelegue.");
            return 0;
        }

        $this->info("Début de la génération des ID pour {$deleguesWithoutId->count()} DELEGUES...");

        // Récupère le dernier ID généré pour continuer la séquence
        $lastDelegue = User::where('type', 'DELEGUE')
            ->whereNotNull('idSetbcDelegue')
            ->orderByRaw('LENGTH(idSetbcDelegue) DESC')
            ->orderBy('idSetbcDelegue', 'DESC')
            ->first();

        $lastIndex = 0;
        if ($lastDelegue && $lastDelegue->idSetbcDelegue) {
            // Convertit de base 36 vers décimal
            $lastIndex = intval(base_convert($lastDelegue->idSetbcDelegue, 36, 10));
        }

        DB::beginTransaction();

        try {
            foreach ($deleguesWithoutId as $user) {
                $lastIndex++;
                
                // Convertit en base 36
                $base36 = strtoupper(base_convert($lastIndex, 10, 36));

                // Formate sur 2 caractères avec des 0 à gauche
                $padded = str_pad($base36, 2, '0', STR_PAD_LEFT);

                // Met à jour le user
                $user->idSetbcDelegue = $padded;
                $user->save();

                $this->info("User ID {$user->id} (DELEGUE) -> {$padded}");
            }

            DB::commit();
            $this->info("Génération terminée avec succès !");
            return 0;
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("Erreur : " . $e->getMessage());
            return 1;
        }
    }
}
