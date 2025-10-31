<?php

namespace App\Console\Commands;

use App\Models\Chargement;
use Illuminate\Console\Command;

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
        $threeMinutesAgo = now()->subMinutes(3)->toDateTimeString();

        // SQL Server syntax
        $affectedRows = \DB::update("
            UPDATE c
            SET c.status = 'En attente'
            FROM chargements c
            INNER JOIN (
                SELECT ci1.chargement_id, ci1.created_at
                FROM chargement_items ci1
                LEFT JOIN chargement_items ci2
                    ON ci1.chargement_id = ci2.chargement_id
                    AND ci1.created_at < ci2.created_at
                WHERE ci2.id IS NULL
            ) last_items ON c.id = last_items.chargement_id
            WHERE c.status = 'Démarré'
            AND last_items.created_at < ?
        ", [$threeMinutesAgo]);

        $this->info("$affectedRows chargement(s) mis en attente après 3 minutes d'inactivité");
    }
}
