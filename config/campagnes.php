<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Campagnes actives
    |--------------------------------------------------------------------------
    |
    | Codes des campagnes de commercialisation actives, de la plus ancienne
    | a la plus recente. Chaque code correspond aux deux dernieres annees de
    | la campagne (ex : "2425" => campagne 2024-2025).
    |
    | Ces codes servent a construire les prefixes de series de scelles renvoyes
    | par l'endpoint /api/v1/scelles-series/infos :
    |     <identifier de la delegation> . <code>
    |
    | La DERNIERE entree est consideree comme la campagne EN COURS (celle
    | renvoyee aux anciennes versions de l'application).
    |
    | Pour ouvrir une nouvelle campagne : ajouter simplement son code ici.
    |
    */

    'codes' => [
        '2324',  // Campagne 2023-2024
        '2425',  // Campagne 2024-2025
        '2627',  // Campagne 2026-2027
    ],

];
