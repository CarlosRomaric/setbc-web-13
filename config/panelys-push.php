<?php

return [

    'host' => env('PANELYS_PUSH_HOST', 'https://partnerapi.panelys.com'),
    'username' => env('PANELYS_PUSH_USERNAME', ''),
    'password' => env('PANELYS_PUSH_PASSWORD', ''),
    'timeout' => env('PANELYS_PUSH_TIMEOUT', 30),
    'connect_timeout' => env('PANELYS_PUSH_CONNECT_TIMEOUT', 10),

    /*
    | Délais dédiés au dépôt par matricule et aux relectures d'état. Courts, parce
    | qu'ils s'exécutent DANS la requête web du mobile : un Push muet ne doit pas
    | retenir un worker (panne du 04/12/2026). Un dépôt sans réponse n'est pas
    | perdu : il part en vérification (push:reconcile-unknown-payments).
    */
    'deposit_timeout' => env('PANELYS_PUSH_DEPOSIT_TIMEOUT', 15),
    'status_timeout' => env('PANELYS_PUSH_STATUS_TIMEOUT', 10),

];
