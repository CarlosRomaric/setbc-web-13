<?php

/*
 * Cache des cartes du tableau de bord (/tableau-bord), rempli en tâche de fond
 * par dashboard:warm-kpis toutes les 10 minutes.
 *
 * Voir App\Services\Dashboard\DashboardKpiCache pour le détail : quels profils
 * sont mis en cache, comment la clé est construite, et pourquoi les profils
 * coopérative restent calculés à la demande.
 */
return [

    // Coupe-circuit : false = toutes les cartes recalculées à chaque ouverture,
    // comme avant (puis php artisan config:cache).
    'enabled' => env('DASHBOARD_KPI_CACHE', true),

    // Magasin de cache (null = celui par défaut, Redis en production).
    'store' => env('DASHBOARD_KPI_CACHE_STORE'),

    // Durée de vie d'une valeur. Plus longue que l'intervalle de la commande
    // (10 min) pour couvrir un passage lent ; si la commande s'arrête, les
    // cartes retombent sur le calcul à la demande au bout de ce délai.
    'ttl_seconds' => (int) env('DASHBOARD_KPI_CACHE_TTL', 1500),

    // Une vue (profil + produit choisi) n'est plus réchauffée si personne ne
    // l'a ouverte depuis ce délai.
    'retention_hours' => (int) env('DASHBOARD_KPI_RETENTION_HOURS', 24),

    // Garde-fous de la commande.
    'max_views' => (int) env('DASHBOARD_KPI_MAX_VIEWS', 60),
    'max_minutes' => (int) env('DASHBOARD_KPI_MAX_MINUTES', 9),

    // Les cartes mises en cache : exactement les appels de public/js/stats.js
    // et des graphiques de resources/views/backend/dashboard/index.blade.php.
    // « /purchase-stats/{year} » est réchauffé pour l'année civile en cours et
    // la précédente (ce que demande le graphique).
    'paths' => [
        '/calculate-total-purchase-weight',
        '/calculate-number-bags',
        '/calculate-number-bags-purchase-year-active',
        '/calculate-total-purchases',
        '/calculate-total-purchases-day',
        '/calculate-total-purchases-month',
        '/calculate-cooperatives',
        '/calculate-actual-stock',
        '/calculate-stock-paiement-failed',
        '/calculate-amount-paiement-failed',
        '/calculate-stock-depot-vente',
        '/calculate-amount-depot-vente',
        '/calculate-amount-paid-card',
        '/calculate-amount-paid-cash',
        '/calculate-weight-offline',
        '/calculate-total-stock-loaded',
        '/calculate-number-of-chargements',
        '/calculate-total-chargement-weight',
        '/calculate-total-pending-payment-amount',
        '/calculate-total-unpaid-depot-vente-amount',
        '/calculate-impacted-farmers',
        '/calculate-total-chargement-day',
        '/calculate-total-chargement-month',
        '/calculate-total-purchase-amount',
        '/calculate-purchase-weight-by-delegation',
    ],

    'year_paths' => [
        '/purchase-stats/{year}',
    ],
];
