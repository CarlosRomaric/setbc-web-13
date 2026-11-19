<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le motif « Problème de connexion » est devenu « Échec de connexion » dans la
 * liste du formulaire « Nouveau ticket » (config/support_tickets.php). On
 * renomme les tickets déjà enregistrés (35 en production au 19/11/2026, y
 * compris d'éventuels tickets supprimés) pour que les graphiques par motif ne
 * montrent pas deux barres pour la même chose.
 */
class RenommerMotifProblemeDeConnexionSupportTickets extends Migration
{
    public const ANCIEN = 'Problème de connexion';
    public const NOUVEAU = 'Échec de connexion';

    public function up()
    {
        DB::table('support_tickets')
            ->where('motif_appel', self::ANCIEN)
            ->update(['motif_appel' => self::NOUVEAU]);
    }

    public function down()
    {
        // Sans retour : après la migration, on ne distingue plus un ticket renommé
        // d'un ticket saisi directement avec « Échec de connexion ».
    }
}
