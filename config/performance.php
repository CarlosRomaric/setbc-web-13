<?php

return [
    // Configuration pour optimiser les performances de recherche
    'search' => [
        // Activer/désactiver l'utilisation de Redis pour le cache des résultats de recherche
        'use_redis_cache' => true,
        
        // Durée de vie du cache en minutes
        'cache_ttl_minutes' => 30,
        
        // Nombre maximum de résultats à charger à la fois (pagination)
        'max_results_per_page' => 50,
        
        // Activer le chargement différé des relations
        'lazy_load_relations' => true,
        
        // Colonnes à indexer pour la recherche rapide
        'indexed_columns' => [
            'purchases' => [
                'reference',
                'year_id',
                'user_id',
                'farmer_id',
                'status',
                'created_at'
            ],
            'purchase_items' => [
                'purchase_id',
                'code'
            ],
            'users' => [
                'agribusiness_id',
                'type'
            ],
            'farmers' => [
                'phone'
            ],
            'years' => [
                'state'
            ]
        ]
    ],
    
    // Configuration pour les requêtes optimisées
    'queries' => [
        // Activer/désactiver les requêtes optimisées
        'optimized_queries' => true,
        
        // Délai d'expiration des requêtes en secondes
        'query_timeout_seconds' => 30,
        
        // Nombre maximum de jointures autorisées dans une requête
        'max_joins_per_query' => 5
    ]
];