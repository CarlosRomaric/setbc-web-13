<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ChangeStatusChargements extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:statut';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Change le statut des chargements après 3min d\'inactivité';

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
        $threeMinutesAgo = now()->subMinutes(3);

        // Dernier scan par MAX(created_at), chargements « Démarré » seulement.
        // L'ancienne requête trouvait le dernier sac par une auto-jointure
        // (ci1.created_at < ci2.created_at) sur tout chargement_items : 2,3
        // milliards de paires en prod (18/11/2026), ~3 min par passage, toutes
        // les 3 min. L'UPDATE tenait pendant ce temps les verrous sur
        // chargements : toutes les mises en pause / clôtures des TPE
        // (lockForUpdate de ClotureChargement) attendaient sa fin, jusqu'à 280 s.
        $affectedRows = DB::table('chargements')
            ->where('status', 'Démarré')
            ->where(
                DB::raw('(SELECT MAX(ci.created_at) FROM chargement_items ci WHERE ci.chargement_id = chargements.id)'),
                '<',
                $this->pourLaBase($threeMinutesAgo)
            )
            ->update(['status' => 'En attente']);

        $this->info("$affectedRows chargement(s) mis en attente après 3 minutes d'inactivité");
    }

    /**
     * Sur SQL Server, une date « Y-m-d H:i:s » est lue selon la langue de la
     * connexion : format sans séparateurs, comme App\Services\Chargement\ClotureChargement.
     */
    private function pourLaBase(Carbon $date): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? $date->format('Y-m-d H:i:s')
            : $date->format('Ymd H:i:s');
    }
}
