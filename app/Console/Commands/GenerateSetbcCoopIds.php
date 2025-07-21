<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Agribusiness;

class GenerateSetbcCoopIds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generate:setbc-coop-ids';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Générez des ID de base36 pour tous les coopératives en fonction de leur position';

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
        // Récupère tous les agribusinesses triés par leur ID (ou autre champ approprié)
        $agribusinesses = Agribusiness::orderBy('id')->get();

        $this->info("Début de la génération des ID SetbcCoop...");

        DB::beginTransaction();

        try {
            foreach ($agribusinesses as $index => $agribusiness) {
                // Convertit l'index (en commençant à 1) en base 36
                $base36 = strtoupper(base_convert($index + 1, 10, 36));

                // Pad à gauche avec des 0 pour avoir 3 caractères
                $padded = str_pad($base36, 3, '0', STR_PAD_LEFT);

                // Met à jour l'agribusiness
                $agribusiness->idSetbcCoop = $padded;
                $agribusiness->save();

                $this->info("Agribusiness ID {$agribusiness->id} -> {$padded}");
            }

            DB::commit();
            $this->info("Génération terminée avec succès !");
            return 0;
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("Erreur lors de la génération: " . $e->getMessage());
            return 1;
        }
    }
}
