<?php

/**
 * ============================================================================
 *  CONFIGURATION MOBILE MONEY
 * ============================================================================
 *
 * Ce fichier ne contient PAS les tarifs. Les frais vivent en base, dans la table
 * « mobile_money_fees », parce qu'ils changent au gré des opérateurs et qu'un
 * gestionnaire doit pouvoir les corriger sans déploiement (écran « Frais Mobile
 * Money »).
 *
 * Ne reste ici que ce qui ne bouge jamais, ou qui relève de la technique.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Les opérateurs Mobile Money reconnus
    |--------------------------------------------------------------------------
    |
    | Source unique de vérité de la liste : le formulaire de saisie d'une règle
    | tarifaire la lit ici, et la validation refuse toute valeur absente de cette
    | liste. Ajouter un opérateur = une ligne de plus, nulle part ailleurs.
    |
    | ⚠️ Les CLÉS doivent rester identiques aux constantes Purchase::MM_OPERATOR_*
    | (ORANGE / MTN / MOOV), car c'est Purchase::operatorForPhone() qui déduit
    | l'opérateur d'un numéro à partir de son préfixe (07/05/01). Si les deux
    | listes divergent, l'application mobile demandera les frais d'un opérateur
    | pour lequel aucune règle ne pourra jamais correspondre.
    |
    */

    'operators' => [
        'ORANGE' => 'Orange Money',
        'MTN' => 'MTN MoMo',
        'MOOV' => 'Moov Money',
    ],

    /*
    |--------------------------------------------------------------------------
    | La devise des montants
    |--------------------------------------------------------------------------
    |
    | Le franc CFA n'a pas de centimes : tous les montants de la grille sont des
    | entiers, et les frais calculés sont arrondis au franc. Cette clé n'est là
    | que pour être renvoyée à l'application mobile, qui s'en sert pour l'affichage.
    |
    */

    'currency' => 'XOF',

    /*
    |--------------------------------------------------------------------------
    | Durée de mise en cache de la grille, en secondes
    |--------------------------------------------------------------------------
    |
    | Chaque application mobile télécharge la grille à la synchronisation. Sans
    | cache, cela ferait une requête SQL par appareil et par synchro, pour des
    | données qui changent quelques fois par an.
    |
    | Le cache est de toute façon vidé dès qu'une règle est enregistrée ou
    | supprimée (voir le modèle MobileMoneyFee) : cette durée n'est qu'un filet de
    | sécurité, pas le mécanisme principal de fraîcheur.
    |
    */

    'fees_cache_seconds' => env('MOBILE_MONEY_FEES_CACHE_SECONDS', 3600),

];
