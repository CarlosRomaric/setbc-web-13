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
        // 1. Récupère uniquement les users DELEGUE triés par ID
        $delegues = User::where('type', 'DELEGUE')->orderBy('id')->get();

        $this->info("Début de la génération des ID pour les DELEGUES...");

        DB::beginTransaction();

        try {
            foreach ($delegues as $index => $user) {
                // 2. Convertit l'index (+1) en base 36 (ex: 10 → 'A')
                $base36 = strtoupper(base_convert($index + 1, 10, 36));

                // 3. Formate sur 2 caractères avec des 0 à gauche (ex: 'A' → '0A')
                $padded = str_pad($base36, 2, '0', STR_PAD_LEFT);

                // 4. Met à jour le user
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
