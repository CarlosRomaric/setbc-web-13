<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\ExpiringDepotVentes::class,
        \App\Console\Commands\ChangeStatusChargements::class,
        \App\Console\Commands\GenerateSetbcCoopIds::class,
        \App\Console\Commands\GenerateSetbcDelegueIds::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('chargement:statut')->everyThreeMinutes()->withoutOverlapping(10);

        // Serveur MCP : révoque les jetons OAuth de Claude au-delà de leur durée
        // de vie (voir la commande). Sans effet tant qu'aucun client MCP n'existe.
        $schedule->command('mcp:expire-tokens')->hourly()->withoutOverlapping();

        // Écran « Statistiques KPI » : recalcule en tâche de fond les vues
        // consultées récemment, pour que l'écran les serve depuis le cache.
        // Ne fait rien quand personne n'a ouvert l'écran depuis 3 h.
        $schedule->command('kpi:warm-statistics')->everyMinute()->withoutOverlapping(15)->runInBackground();

        // Tableau de bord (/tableau-bord) : recalcule d'avance les cartes des
        // profils nationaux et DELEGATION consultés depuis 24 h, une carte à la
        // fois (voir App\Services\Dashboard\DashboardKpiCache). Coupe-circuit :
        // DASHBOARD_KPI_CACHE=false.
        $schedule->command('dashboard:warm-kpis')->everyTenMinutes()->withoutOverlapping(15)->runInBackground();

        // Règlement des transferts mobile money producteurs (backoff géré par la commande)
        $schedule->command('farmer-payouts:check-status')->everyTwoMinutes()->withoutOverlapping();

        // Sorts INCONNUS : dépôts Push sans réponse (paiement_failed en vérification)
        // et opérations Mobile Money restées SENT. Relus chez Push avec le même
        // backoff que ci-dessus, puis confirmés (achat PAYE) ou libérés pour relance.
        //
        // ⚠️ DÉSACTIVÉE (décision du 11/12/2026, pas de passage automatique en prod).
        // Sans elle, un paiement en vérification reste bloqué (relance refusée dans
        // l'application et dans Nova) : lancer la commande à la main pour le débloquer.
        // $schedule->command('push:reconcile-unknown-payments')->everyTwoMinutes()->withoutOverlapping();

        // Filet de rattrapage de l'état du paiement producteur.
        //
        // Push nous le pousse par webhook, mais sans attendre d'accusé de réception :
        // une livraison manquée ne serait rattrapée qu'au prochain basculement
        // d'interrupteur, qui peut être dans plusieurs semaines. On relit donc
        // périodiquement, faute de quoi une seule perte nous ferait afficher aux
        // délégués l'inverse de la réalité pendant toute une campagne.


        $schedule->command('push:sync-producer-payout-status')->everyFifteenMinutes()->withoutOverlapping();





        // $schedule->command('zip:allSealeds')->withoutOverlapping()->everyTenMinutes();

        // Purchase ZIP generation - Optimized with incremental updates
        // Old (commented): Full rewrite every 10 minutes - slow and inefficient
        // $schedule->command('zip:purchasesAll')->withoutOverlapping()->everyTenMinutes();

        // New: Incremental updates every 10 minutes - 95% faster!
        // Only processes cooperatives with transactions in last 10 minutes
        // Appends new items to existing files instead of full rewrite
        // ⚠️ Interrupteur : ZIP_PURCHASES_INCREMENTAL=false le suspend sans
        // redéploiement (voir config/zip_purchases.php). Coupé une première fois
        // le 24/09/2026 : ses lectures bloquaient l'enregistrement des achats.
        $schedule->command('zip:purchasesAll --recent-only --minutes=10 --incremental')
            ->when(fn () => config('zip_purchases.incremental_enabled'))
            ->withoutOverlapping(5) // Prevent overlapping with 5-min timeout
            ->everyTenMinutes()
            ->runInBackground();

        // Daily full rebuild at 2 AM for data integrity and cleanup
        $schedule->command('zip:purchasesAll --recent-only --days=1')
            ->dailyAt('02:00')
            ->runInBackground();

        $schedule->command('zip:create --type=all')->daily()->at('00:30');
        // Zip des numéros de tous les producteurs, téléchargé par les TPE
        // (GET /api/v1/farmers/phones/archive). Une lecture de la table farmers
        // par heure, quel que soit le nombre de TPE qui se synchronisent.
        $schedule->command('zip:farmer-phones')->hourly()->withoutOverlapping()->runInBackground();
        $schedule->command('bank:rechargements')->daily()->at('06:00');
        $schedule->command('dv:notify')->daily()->at('07:00');
        $schedule->command('depotventes:expiring')->daily()->at('08:00');

        // Exports que le mail n'a pas pu livrer : effacés à expiration (7 jours).
        $schedule->command('export-files:purge')->dailyAt('03:00');

        // Alerte mail quand le disque dépasse 90 %. Volontairement SANS
        // withoutOverlapping() : son verrou vit dans le cache, qui cesse
        // d'écrire justement quand le disque est plein. En arrière-plan pour ne
        // pas attendre les tâches lentes de :00 et :30 (paiements, chargements,
        // zip:create à 00:30) : ce mode ne pose aucun verrou dans le cache.
        $schedule->command('disque:surveiller')->everyThirtyMinutes()->runInBackground();

        // Journal monitoring_activities : efface au-delà d'un an, les plus
        // anciennes d'abord, plafonné par passage (voir la commande). La nuit,
        // quand il n'y a presque pas d'achats.
        $schedule->command('monitoring-activities:purge')
            ->dailyAt('03:30')
            ->withoutOverlapping(60)
            ->runInBackground();

        // Carnets utilisés avant la création de leur lot : à régulariser par
        // « sealed:create ». N'envoie rien s'il n'y a rien à signaler.
        $schedule->command('sealeds:auto-created-report')->dailyAt('07:30');
        $schedule->command('excel:cooperative')->weekly()->sundays()->at('12:00');
        $schedule->command('excel:transactions')->weekly()->sundays()->at('12:05');


        // Generate SETBC IDs for new cooperatives and delegates
        // Reprise des agréments du Conseil (SICOPS/SYDORE) en demandes de création
        // de coopérative, pour supprimer la double saisie du formulaire public.
        //
        // Horaire, et non toutes les quelques minutes, pour trois raisons : un
        // agrément accordé n'a aucune urgence à la minute ; la relecture complète
        // de agrement_op passe par un serveur lié qui n'est pas rapide ; et chaque
        // candidat déclenche des appels vers Push pour contrôler ses numéros.
        //
        // ⚠️ Inerte tant que CCC_IMPORT_ENABLED n'est pas à true, et tant que
        // « ccc:import-agrements --bootstrap » n'a pas été lancé une fois à la main.
        $schedule->command('ccc:import-agrements')->hourly()->withoutOverlapping(30);

        // Ouverture de la campagne aux seules coopératives agréées.
        //
        // À 20 après l'heure, et non à l'heure ronde : l'import ci-dessus doit
        // avoir fini de rafraîchir le miroir, sinon cette commande travaillerait
        // sur la photographie du passage précédent et une coopérative agréée
        // attendrait une heure de plus.
        //
        // --no-interaction est INDISPENSABLE : sans lui, la confirmation
        // interactive renverrait « non » sous cron et la commande s'annulerait
        // à chaque passage, sans que rien ne le signale.
        //
        // Elle refuse de tourner si le miroir est vide — une panne d'import ne
        // doit jamais se traduire par la fermeture de 2 700 coopératives.
        $schedule->command('cooperatives:aligner-sur-agrements --appliquer --no-interaction')
                 ->hourlyAt(20)
                 ->withoutOverlapping();

        $schedule->command('generate:setbc-coop-ids')->hourly();
        $schedule->command('generate:setbc-delegue-ids')->hourly();

        // $schedule->command('inspire')->hourly();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
