<?php

/**
 * ============================================================================
 *  CONFIGURATION DES FRAIS
 * ============================================================================
 *
 * Ce fichier ne contient PAS les montants. Les frais vivent en base, dans la
 * table « fees », parce qu'ils sont décidés par le métier et qu'un gestionnaire
 * doit pouvoir les corriger sans déploiement (écran « Frais »).
 *
 * Ne reste ici que ce qui relève de la technique.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | La devise des montants
    |--------------------------------------------------------------------------
    |
    | Le franc CFA n'a pas de centimes : les frais sont des entiers. Cette clé
    | n'est là que pour être renvoyée à l'application mobile, qui s'en sert pour
    | l'affichage.
    |
    */

    'currency' => 'XOF',

    /*
    |--------------------------------------------------------------------------
    | Durée de mise en cache du barème, en secondes
    |--------------------------------------------------------------------------
    |
    | Chaque application mobile relit le barème à la synchronisation. Sans cache,
    | cela ferait une requête SQL par appareil et par synchro, pour une donnée qui
    | change quelques fois par an.
    |
    | Le cache est de toute façon vidé dès qu'un barème est enregistré, activé ou
    | supprimé (voir le modèle Fee) : cette durée n'est qu'un filet de sécurité,
    | pas le mécanisme principal de fraîcheur.
    |
    */

    'cache_seconds' => env('FEES_CACHE_SECONDS', 3600),

];
