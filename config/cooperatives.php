<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Limite de producteurs pré-enregistrés par coopérative
    |--------------------------------------------------------------------------
    |
    | Une coopérative ne peut pas avoir plus de « prefarmer_limit » producteurs
    | pré-enregistrés (farmers.kyc = '-2'), tous délégués confondus. Dès que son
    | total atteint la limite, farmers-synchronisation refuse les nouveaux.
    |
    | Le total est recompté à chaque synchro : un pré-enregistré qui passe au
    | KYC (ou qui est supprimé) libère donc une place.
    |
    | Modifiable par environnement sans déploiement de code :
    | COOPERATIVE_PREFARMER_LIMIT=15 dans le .env, puis php artisan config:cache.
    |
    | ⚠️ Pas de simple (int) : (int) '' et (int) 'abc' valent 0, et une limite
    | à 0 bloquerait TOUTES les coopératives sans la moindre erreur. On
    | n'accepte qu'un entier ≥ 0 ; une valeur vide, non numérique ou négative
    | retombe sur 10. « 0 » reste possible, pour bloquer volontairement.
    |
    */
    'prefarmer_limit' => filter_var(env('COOPERATIVE_PREFARMER_LIMIT', 10), FILTER_VALIDATE_INT, [
        'options' => ['default' => 10, 'min_range' => 0],
    ]),

    /*
    |--------------------------------------------------------------------------
    | Push Agri Business Campagne 2025 Cooperatives
    |--------------------------------------------------------------------------
    |
    | List of cooperative reference codes for Push Agri business campaign 2025
    |
    */
    'push_agri_2025' => [
        'SC070565',
        'SC070109',
        'SC070154',
        'SC070322',
        'SC070074',
        'SC070321',
        'SC070376',
        'SC070269',
        'SC070294',
        'SC070620',
        'SC090254',
        'SC090568',
        'SC090479',
        'SC090162',
        'SC090365',
        'SC090534',
        'SC090086',
        'SC090332',
        'SC090185',
        'SC120095',
        'SC120038',
        'SC120493',
        'SC120142',
        'SC120488',
        'SC120024',
        'SC120104',
        'SC120689',
        'SC120092',
        'SC120666',
        'SC060025',
        'SC060095',
        'SC060259',
        'SC060309',
        'SC060769',
        'SC060647',
        'SC060435',
        'SC060697',
        'SC060098',
        'SC060170',
        'SC040242',
        'SC040073',
        'SC040083',
        'SC040177',
        'SC040242',
        'SC040163',
        'sc040006',
        'SC040018',
        'SC040308',
        'SC040063',
        'SC080019',
        'SC081417',
        'SC081021',
        'SC082142',
        'SC081282',
        'SC070269',
        'SC080727',
        'SC081904'

    ],
];
