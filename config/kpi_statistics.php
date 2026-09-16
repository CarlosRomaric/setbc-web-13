<?php

/*
 * Rafraîchissement de fond de l'écran « Statistiques KPI »
 * (/api/v1/mobile-statistics), par la commande kpi:warm-statistics.
 *
 * Chaque vue consultée (onglet + filtres + dates) est recalculée en tâche de
 * fond avec le code même de l'écran, puis mise en cache : l'écran la sert sans
 * attendre, avec les mêmes chiffres. Une vue n'est plus rafraîchie une fois
 * qu'on ne la demande plus depuis `keep_warm_seconds`.
 */
return [
    'warm' => [
        'enabled' => env('KPI_STATISTICS_WARM', true),

        // Âge maximal d'une vue rafraîchie. 300 s = la durée du cache de l'écran
        // avant ce mécanisme : les chiffres ne sont jamais plus anciens qu'avant.
        'refresh_seconds' => [
            'today' => 120,
            'default' => 300,
        ],

        // Durée pendant laquelle une vue reste rafraîchie après sa dernière consultation.
        'keep_warm_seconds' => 3 * 3600,

        // Plafond du nombre de vues rafraîchies : borne la charge imposée à la
        // base (la route n'est pas authentifiée). Au-delà, les vues consultées
        // le moins récemment sortent du rafraîchissement.
        'max_tracked' => 12,

        // Onglets fixes de l'écran, gardés au chaud dès que l'écran s'ouvre sans filtre.
        'fixed_periods' => ['today', 'yesterday', 'last_week', 'last_month', 'campaign_start', 'mid_campaign'],
    ],
];
